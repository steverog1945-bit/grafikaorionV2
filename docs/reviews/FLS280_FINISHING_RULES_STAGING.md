# FLS280 — Aturan Finishing Banner (STAGING, MENUNGGU PERSETUJUAN OWNER)

Status: **STAGING / TERBUKTI DI BROWSER — V2 BELUM DIUBAH**
Tanggal: 2 Desember 2026
Branch staging: `feat/fls280-finishing-staging`
Basis V2: `b3ef9fbd` (HEAD V2, tidak disentuh)
Database uji: `percetakan_erp_finishing_testing` (MySQL port 3307, terisolasi, data sintetis)
Commit staging: `993c33261319c59912429f4bb14e368309171104` (kode + bukti + laporan).
Aplikasi uji: `php -S 127.0.0.1:8899` dengan env staging ditanam di proses (tanpa `.env` produksi)

## 1. Keputusan owner yang diuji

| Aturan | Perilaku |
|---|---|
| Potong press gambar | Jasa potong manual; Rp450/meter potong, minimum charge Rp2.000 per item. |
| Slobokan | Mengubah ukuran pesanan: 100×50 + atas-bawah → **100×62**; kiri-kanan → **112×50**; 4 sisi → **112×62**. Biaya finishing **Rp0**; harga mengikuti ukuran baru per tier. |
| Lebihan 2,5 cm | **Rp0**; tidak mengubah ukuran tagihan, hanya menambah bahan (100×50 → bahan 105×55). |
| Mata ayam pojok standar | **4 pcs otomatis** per unit, **Rp0**, ikut nota/SPK/produksi/stok. |
| Mata ayam tambahan | **Rp700/pcs** sesuai permintaan, memotong stok. |

## 2. Implementasi (staging)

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

UI `penjualan/create.blade.php` (staging) kini mengenal `sisi`, `ubah_ukuran`,
dan `tambah_*`: menampilkan ukuran tagihan vs ukuran bahan serta menghitung
subtotal dari ukuran tagihan.

## 3. Bukti uji otomatis (staging terisolasi)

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

## 4. Bukti live browser (ERP staging, bukan mockup)

Lingkungan: Chrome 152, viewport **850×777 CSS px** (layout desktop ≥768 px),
login `admin` (role Administrator staging), data sintetis.

### 4.1 Slobokan 100×50 → 100×62

- Route: `/penjualan/kasir`
- Input 100×50, tambah `Slobokan Atas-Bawah`.
- Layar menampilkan: *"Finishing mengubah ukuran: ukuran tagihan menjadi
  100 × 62 cm; bahan 100 × 62 cm."*
- Harga estimasi **Rp15.500** untuk **0,62 m²** × Rp25.000.
- Tersimpan sebagai nota `UJI-20261202-001` (`id_transaksi=12`).

![Kasir slobokan 100x62](assets/fls280-staging/01-kasir-slobokan-100x62.png)

![Keranjang slobokan](assets/fls280-staging/02-keranjang-slobokan.png)

Bukti database nota 001:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **62** |
| `biaya_cetak` / `subtotal` | 15.500 / 15.500 |
| Finishing Slobokan | `qty_pakai=2`, `biaya=0` |
| Finishing Mata Ayam Pojok | `qty_pakai=4`, `biaya=0`, catatan `Standar FLS280` |
| Bahan cetak | 0,6200 m² (stok 100 → 99,38) |
| Bahan mata ayam | 4 pcs (stok 500 → 496) |

![Nota slobokan](assets/fls280-staging/04-nota-slobokan.png)

### 4.2 Potong press + lebihan + mata ayam tambahan

- Input 100×50, tambah `Potong Press Gambar`, `Lebihan 2,5 cm`, dan
  `Mata Ayam Tambahan` qty 2.
- Layar: Potong Press **Rp2.000** (minimum charge; potong 50×25 dari media
  100×50), Lebihan **Rp0**, Mata Ayam Tambahan **2 × Rp700 = Rp1.400**,
  Total Finishing **Rp3.400**.
- Catatan ukuran: *"ukuran bahan menjadi 105 × 55 cm"*; tagihan tetap 0,5 m².
- Subtotal **Rp15.900** (cetak 12.500 + finishing 3.400).
- Tersimpan sebagai nota `UJI-20261202-002` (`id_transaksi=13`).

![Kasir potong press, lebihan, mata ayam tambahan](assets/fls280-staging/03-kasir-potong-lebihan-extra-eyelets.png)

Bukti database nota 002:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **50** (tagihan tidak berubah) |
| `biaya_cetak` / `biaya_finishing` / `subtotal` | 12.500 / 3.400 / 15.900 |
| Potong Press | potong 50×25, media 100×50, `biaya=2.000` |
| Lebihan 2,5 cm | `qty_pakai=3`, `biaya=0` |
| Mata Ayam Tambahan | `qty_pakai=2`, `biaya=1.400` |
| Mata Ayam Pojok otomatis | `qty_pakai=4`, `biaya=0` |
| Bahan cetak | **0,5775 m²** = 105×55 (stok 99,38 → 98,8025) |
| Bahan mata ayam | 2 + 4 = 6 pcs (stok 496 → 490) |

![Nota potong press, lebihan, mata ayam tambahan](assets/fls280-staging/05-nota-potong-lebihan-extra.png)

### 4.3 Kartu stok (dari DB staging)

| Nota | Bahan | Qty OUT | Stok |
|---|---|---|---|
| UJI-20261202-001 | Banner (id 17) | 0,6200 m² | 100 → 99,38 |
| UJI-20261202-001 | Mata ayam (id 16) | 4 pcs | 500 → 496 |
| UJI-20261202-002 | Banner (id 17) | 0,5775 m² | 99,38 → 98,8025 |
| UJI-20261202-002 | Mata ayam (id 16) | 2 pcs + 4 pcs | 496 → 490 |

## 5. Keterbatasan yang jujur

- **Cetak SPK** (`/spk/nota/{id}/print`) membuka dialog print native sehingga
  tab browser tidak responsif; tidak dijadikan bukti screenshot. Isi finishing
  yang sama sudah terbukti di detail nota dan tabel `transaksi_detail_finishing`.
- **Papan Produksi** (`/produksi`) dan daftar **SPK** masih kosong karena nota
  berstatus `Menunggu Kasir` (belum masuk antrean produksi). Bukan kegagalan
  aturan finishing; alur status produksi tidak diubah.
- Belum diuji lewat UI: edit nota, order susulan, pembatalan penuh, dan reversal
  lewat tombol. Reversal sudah diuji otomatis (tes 5).
- `public/storage` staging tidak ada; hanya memengaruhi tampilan gambar
  thumbnail, bukan data atau harga.
- Harga tier live memakai data sintetis: 0,01–0,99 m² = Rp25.000/m²;
  ≥1 m² = Rp20.000/m².

## 6. Yang belum diubah

- **V2 tidak disentuh.** Tidak ada migration, service, view, route, atau tes V2
  yang diubah. Semua perubahan berada di worktree staging.
- Tidak ada merge, deploy, atau akses produksi/`.env`/`oriondb`.

## 7. Persetujuan yang diminta

1. Setujui aturan dan harga di tabel bagian 1.
2. Setujui bahwa slobokan mengubah ukuran pesanan (bukan sekadar bahan) dan
   lebihan hanya menambah bahan.
3. Setelah disetujui: port migration + service + seeder + tes + JS UI ke V2
   pada branch yang ditunjuk, lalu uji ulang di staging V2.
