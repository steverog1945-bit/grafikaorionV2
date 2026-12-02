# FLS280 — Aturan Finishing Banner (USULAN, STAGING SAJA)

Status: **STAGING / MENUNGGU PERSETUJUAN OWNER** — belum ada perubahan di V2.
Tanggal: 2 Desember 2026
Branch staging: `feat/fls280-finishing-staging`
Basis: `b3ef9fbd` (HEAD V2 saat pengujian)
Database uji: `percetakan_erp_finishing_testing` (MySQL port 3307, terisolasi, data sintetis)

## 1. Temuan awal (kenapa bahan tidak terpakai)

- Stok bahan cetak dipotong **saat checkout**, bukan saat produksi/finishing.
  Produksi hanya mengembalikan stok bila order dibatalkan.
- Finishing hanya memotong bahan bila `finishing.id_bahan` terisi **dan**
  `qty_bahan_per_satuan > 0`. Sebelum usulan ini hanya Styrofoam yang tertaut.
- Tidak ada aturan "4 mata ayam per FLS280"; qty finishing default = qty produk
  dan bisa diubah manual.
- `bom_finishing` hanya data tampilan master produk; checkout/POS tidak membacanya.

## 2. Referensi standar percetakan (riset online)

- **Mata ayam (eyelet)**: minimal di 4 sudut; jarak antar mata ayam ±50 cm
  (30–50 cm untuk outdoor); dipasang 2–3 cm dari tepi setelah lipatan.
- **Selongsong/slobokan**: lebar lipatan mengikuti diameter tiang; 8–10 cm umum
  untuk tiang ±3 cm. Kebijakan owner: **6 cm per sisi** yang dipakai.
- **Lebihan/bleed**: 2,5 cm per sisi adalah standar umum digital printing di
  Indonesia; area aman teks 3–5 cm dari tepi.
- **Potong press gambar**: potong presisi mengikuti tepi desain lalu press
  pinggir (seaming), tanpa sisa bahan berlebih.

Sumber: ciptagrafika.com, wellenprint.com, lautandisplay.com, nacetak.com
(artikel jenis finishing banner/spanduk), ringkasan penelusuran Google
(jarak mata ayam, ukuran selongsong, lebihan 2,5 cm).

## 3. Aturan yang diusulkan (data-driven, bukan kode per produk)

Kolom baru pada master `finishing`:

| Kolom | Arti |
|---|---|
| `otomatis_kelompok` | kelompok produk yang selalu mendapat finishing ini (mis. `FLS280`) |
| `qty_otomatis_per_unit` | qty yang disuntikkan per unit produk (4 pojok) |
| `sisi_panjang`, `sisi_lebar` | sisi yang dikenai finishing (tarif per meter sisi) |
| `tambah_panjang_cm`, `tambah_lebar_cm` | tambahan bahan (total kedua sisi) untuk BOM |

Baris master FLS280:

| Finishing | Metode | Harga usulan | Bahan | Efek |
|---|---|---|---|---|
| Potong Press Gambar | luas (m²) | 3.000/m² | – | jasa potong + press |
| Slobokan Atas-Bawah | sisi | 5.000/m | – | +12 cm lebar bahan (6 cm × 2 sisi) |
| Slobokan Kiri-Kanan | sisi | 5.000/m | – | +12 cm panjang bahan |
| Slobokan 4 Sisi | sisi | 5.000/m | – | +12 cm panjang & lebar |
| Lebihan 2,5 cm | sisi | 0 | – | +5 cm panjang & lebar (2,5 cm/sisi) |
| Mata Ayam Pojok (Standar) | quantity | 1.500/pcs | MATA-AYAM | **otomatis 4 pcs/unit**, masuk nota |
| Mata Ayam Tambahan | quantity | 1.500/pcs | MATA-AYAM | qty sesuai permintaan |

Perilaku checkout:

1. **Auto finishing**: untuk produk dengan `kelompok_minimum = FLS280`,
   `Mata Ayam Pojok (Standar)` disuntikkan sebelum validasi/penagihan bila
   operator belum memilihnya. Ikut tersimpan di `transaksi_detail_finishing`,
   SPK, produksi, snapshot bahan, dan reversal.
2. **Qty mata ayam**: 4 pcs × qty produk. Tambahan memakai baris
   `Mata Ayam Tambahan` dengan qty manual; total keduanya yang memotong stok.
3. **Bahan cetak**: BOM dihitung dari `p_bahan = p + tambahan`,
   `l_bahan = l + tambahan`. Tagihan, minimum order, dan harga tetap memakai
   ukuran bersih pesanan.
4. **Stok finishing**: mekanisme lama tidak berubah — bahan finishing dipotong
   di checkout lewat `finishing.id_bahan` + `qty_bahan_per_satuan`; reversal
   mengembalikan persis snapshot.
5. **Batas finishing**: 5 baris manual + baris otomatis.

## 4. Bukti uji (staging terisolasi)

`php vendor/bin/phpunit --filter='FinishingBahanTerpakaiTest|MinimumLuasAkumulasiTest|Fls280FinishingRulesTest'`

- **17 tes, 106 assertion — OK** (5 tes baru FLS280 + 12 tes regresi finishing/minimum).
- Tes baru `Fls280FinishingRulesTest` (32 assertion):
  1. 100×50 tanpa finishing → baris mata ayam pojok otomatis 4 pcs, biaya 6.000,
     stok mata ayam 1000→996, bahan cetak 100→99,5 m².
  2. Slobokan atas-bawah → qty 1 m, biaya 5.000, bahan dipotong 0,62 m²
     (100×62), stok 99,38.
  3. Lebihan 2,5 cm → qty 3 m, biaya 0, bahan 0,5775 m² (105×55), subtotal
     tetap 16.000 (tidak berubah karena lebihan).
  4. Mata ayam tambahan 6 → baris otomatis 4 + tambahan 6, stok 990,
     biaya finishing 15.000.
  5. Reversal → bahan cetak 100 dan mata ayam 1000 kembali, snapshot bersih.

## 5. Keterbatasan / belum diuji

- **UI visual belum diambil**: baris master akan muncul di selector finishing
  yang sudah ada, tetapi kalkulasi harga sisi di `penjualan/create.blade.php`
  belum mengenal metode `sisi` (server tetap menghitung benar saat simpan).
  Perlu penyesuaian JS kecil saat port ke V2.
- Belum diuji: edit nota, susulan, pembatalan SPK penuh lewat UI, cetak nota.
- Harga di atas **placeholder** (3.000/m², 5.000/m, 1.500/pcs) — perlu
  konfirmasi owner.
- V2 tidak disentuh; tidak ada merge/deploy.

## 6. Keputusan yang perlu persetujuan owner

1. Apakah `Lebihan 2,5 cm` selalu otomatis (standar) atau tetap opsional?
2. Apakah slobokan cukup dipecah menjadi 3 baris (atas-bawah, kiri-kanan,
   4 sisi), atau perlu input sisi bebas?
3. Harga jasa: potong press 3.000/m², slobokan 5.000/m, mata ayam 1.500/pcs —
   benar?
4. Mata ayam standar selalu 4 pojok per unit, tanpa aturan jarak otomatis
   per 50 cm untuk banner besar?
5. Setelah disetujui: port migration + service + seeder + tes ke V2, lalu
   sesuaikan JS tampilan harga `sisi`.
