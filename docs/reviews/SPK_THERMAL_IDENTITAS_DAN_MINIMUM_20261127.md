# SPK thermal: identitas kerja dan minimum luas

Tanggal: 27 November 2026
Branch: `feature/chat-sticky-v2`
Status: visual thermal diuji dan diterapkan; perubahan aturan minimum luas BELUM diterapkan, menunggu keputusan owner.

## 1. Perubahan visual cetak thermal SPK

Permintaan: nama file, produk, dan ukuran dibuat lebih profesional, serta ukuran inputan operator tidak ditampilkan.

Yang diubah hanya halaman `spk.print` berformat `thermal`, yang memasang class `body.spk-rapat`:

- `resources/views/spk/_spk-sheet.blade.php`
  - Blok `Nama File / Produk / Ukuran / Qty` diganti blok `.identitas-kerja`.
  - Nama file menjadi judul kerja.
  - Produk dan qty order/cetak menjadi baris ringkas.
  - `p x l cm` tidak lagi dicetak.
  - Luas ditampilkan dalam `m²` hasil hitung sistem. Baris lama yang belum punya `qty_hitung` dihitung ulang dari `p_ukuran * l_ukuran / 10000 * qty`.
  - Cabang `A4/continuous` tetap memakai tabel lama, termasuk baris `p x l cm`.
- `resources/views/partials/print-style.blade.php`
  - `.identitas-kerja` memakai garis aksen `currentColor`, `padding-left: 6px`, `font-size: 12px`, dan `line-height: 1.2`.
  - `currentColor` dipakai karena token CSS tidak tersedia pada dokumen cetak mandiri; `var(--ink-900)` membuat deklarasi border gugur saat diuji.

Bukti visual: `docs/reviews/assets/spk-thermal-identitas-profesional-20261127.png` (PNG dari halaman ERP V2 yang login, auto-print dinonaktifkan hanya di dalam iframe pengukuran).

## 2. Hasil uji visual

- PASS: `php artisan view:cache`.
- PASS: ERP asli `/spk/1088/print/thermal` merender `.identitas-kerja` dengan border `2px solid rgb(0, 0, 0)`, `padding-left: 6px`, `font-size: 12px`.
- PASS: teks cetak tidak lagi memuat pola `<angka> x <angka> cm`; mengandung `Luas hitung`.
- PASS: `/spk/nota/882/print/thermal` tetap normal dan tidak memakai blok baru karena memakai daftar kerja tersendiri.
- PASS: `AksesLengkapDanQrTest|SpkLengkapTest`: 10 test, 55 assertion.
- NOT TESTED: cetakan fisik 80 mm pada printer 1-bit. Perlu pemeriksaan operator apakah garis aksen 2px tetap terbaca.

## 3. Temuan minimum luas: nota Bunga ORG-20261126-009

Nota ditelusuri read-only dari ERP V2 yang login: `/penjualan/riwayat?q=1126-009` lalu `/penjualan/826`.

| Item | Produk | Ukuran input | Luas | Biaya cetak |
|---|---|---|---:|---:|
| 1 | FLS280 1.1m | 100 x 37 cm | 0,37 m² | 6.660 |
| 2 | FLS280 1.1m | 100 x 50 cm | 0,50 m² | 9.000 |

Total 0,87 m² dan total nota 15.660. Kedua baris memakai produk yang sama.

Penyebab tersimpannya transaksi bukan aturan akumulasi 15 November, melainkan pengecualian lama 14 November di `app/Services/PenjualanCheckoutService.php:979-1016` dan `:1612-1633`: produk yang sama muncul dua baris atau lebih, maka minimum luas ditiadakan. Frontend melakukan hal yang sama di `resources/views/penjualan/create.blade.php:4190`.

Aturan V2 saat ini, dibuktikan oleh `tests/Feature/Tahap3OutdoorMinTest.php`:

| Kasus | Hasil |
|---|---|
| Satu baris di bawah minimum | Ditolak, kecuali finishing mengandung `styrofoam` |
| Dua baris produk berbeda, sekelompok, total masih kurang | Boleh disimpan; selisih ditagih ke baris terbesar |
| Dua baris produk sama | Boleh disimpan; minimum ditiadakan seluruhnya, luas aktual yang ditagih |

Jadi untuk nota 826, jawabannya: menurut kebijakan yang disebut owner yaitu dua item di bawah 1 m² tidak boleh disimpan atau tetap ditagih 1 m², hasil ini TIDAK sesuai. Menurut source V2 saat ini, hasil ini sesuai dengan pengecualian produk sama yang masih aktif.

## 4. Perbandingan dengan erpv3

Pemeriksaan source `C:\repos\erpV3` branch `visual/pro-direction`, HEAD `c3a2232472ba1cd6fc77de7b4f5d7c994d1ead39`:

- Tidak ada kode aktif yang mengubah ukuran input menjadi 1 m². Yang ada hanya komentar warisan di `resources/views/penjualan/create.blade.php:2690-2696` dan `:3111-3116` yang menyatakan hard-minimum lama sudah dihapus.
- `app/Services/PenjualanCheckoutService.php:861-886` memakai luas aktual `(p * l / 10000) * qty`.
- `app/Services/PenjualanCheckoutService.php:1154-1195` menjumlahkan luas per kelompok, menghitung selisih, lalu menagih selisih ke baris terbesar.
- `tests/Feature/Tahap3OutdoorMinTest.php:116-129` menegaskan dua baris produk yang sama tetap digabung: 0,6 + 0,3 ditagih total 1,0, ukuran/qty di DB tetap aktual, dan penanda `is_minimum_order` hanya di baris terbesar.
- Tidak ada pengecualian "produk sama dua baris" seperti di V2.

Artinya perilaku erpv3 yang dimaksud adalah penagihan minimal 1 m², bukan perubahan ukuran input operator. Untuk nota 826, erpv3 akan menagih selisih 0,13 m², tetapi kedua baris tetap menyimpan ukuran 100 x 37 cm dan 100 x 50 cm.

Runtime test erpv3 BLOCKED: `php vendor/bin/phpunit --filter='Tahap3OutdoorMinTest'` gagal sebelum eksekusi karena `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost'` pada `percetakan_erp_testing` port 3306. Tidak ada kredensial yang ditebak atau dibaca dari `.env`.

## 5. Uji regresi V2

Perintah: `$env:DB_PORT='3307'; php vendor/bin/phpunit --no-coverage --filter='MinimumLuasAkumulasiTest|Tahap3OutdoorMinTest|MinimumLuasRekonsiliasiTest|MinimumLuasKelompokTest|MinimumLuasFragmenTest'`

Hasil: 42 test, 228 assertion, PASS.

### Reproduksi nota Bunga 826

Test baru `Tahap3OutdoorMinTest::test_nota_bunga_826_dua_baris_produk_sama_lolos_luas_aktual`
memakai persis dua ukuran nota tersebut, produk `FLS280 1.1m`, `min_luas_total = 1`,
tarif `18.000`, tanpa perubahan source aturan minimum. Hasilnya PASS: 1 test, 11 assertion.

- `POST /penjualan/store` kembali OK, jadi nota Bunga memang lolos simpan.
- Baris 1: `100 x 37 cm`, subtotal `6.660`.
- Baris 2: `100 x 50 cm`, subtotal `9.000`.
- `is_minimum_order = 0` pada kedua baris, tidak ada fragmen “Minimum Order”.
- `biaya_minimum = 0` pada kedua baris, jadi tidak ada surcharge selisih minimum yang tersimpan.
- Total nota `15.660`, sesuai nota asli.

Jadi jawaban untuk “apakah bisa disimpan lolos ke keranjang?” adalah YA pada V2 saat ini.
Jawaban untuk “total sudah benar jadi 1 m²?” adalah TIDAK: total tagihan tetap `0,87 m²`
(`15.660`), bukan `1 m²` (`18.000`). Yang bernilai `1` di source hanyalah batas
`min_luas_total` dan lantai tier `max($qtyHitung, 1)` di
`PenjualanCheckoutService.php:1180` yang dipakai untuk acuan `harga_standar`,
bukan untuk `biaya_cetak`/`subtotal` saat role boleh mengubah harga.

Probe sementara dengan ekspektasi aturan erpv3, tanpa mengubah source, menghasilkan
FAIL yang diharapkan: total aktual `15.660` tidak sama dengan `18.000` yang seharusnya
muncul bila selisih `0,13 m²` ditagih. File probe sudah dihapus, tidak ikut di-commit.

Ini membuktikan aturan lama V2 masih utuh, termasuk pengecualian produk sama. Bila owner memutuskan mengikuti erpv3, test berikut harus diubah lebih dulu karena ekspektasinya berubah:

- `Tahap3OutdoorMinTest::test_0_6_plus_0_3_produk_sama_minimum_ditiadakan`
- `Tahap3OutdoorMinTest::test_lantai_panjang_lebar_produk_sama_minimum_ditiadakan`
- `MinimumLuasAkumulasiTest` dan `MinimumLuasRekonsiliasiTest` pada cabang produk sama.

## 6. Keputusan

Perubahan backend minimum luas SENGAJA tidak diterapkan pada sesi ini. Ada dua kebijakan yang bertentangan:

1. Instruksi owner saat ini: dua item di bawah 1 m² tidak boleh disimpan atau tetap ditagih 1 m².
2. Source V2 saat ini: dua baris produk sama membebaskan minimum.
3. Source erpv3 saat ini: dua baris produk sama tetap digabung dan ditagih selisih, tanpa mengubah ukuran input.

Diperlukan konfirmasi owner apakah pengecualian produk sama di V2 harus dicabut dan diganti dengan aturan erpv3. Setelah konfirmasi, perubahan dibuat dengan test baru lebih dulu, lalu dijalankan pada DB uji terisolasi 3307.

## 7. Ringkasan validasi

- PASS: `git diff --check`, `php artisan view:cache`.
- PASS: uji SPK 10 test, 55 assertion.
- PASS: uji minimum luas V2 42 test, 228 assertion, termasuk reproduksi nota Bunga 826.
- PASS: render ERP asli untuk SPK satuan dan daftar SPK.
- FAIL: 1 probe sementara dengan ekspektasi erpv3, `15.660` berlawanan dengan `18.000`. Ini bukan regresi dan sengaja dihapus setelah dijalankan.
- NOT TESTED: cetak fisik 80 mm, runtime test erpv3.
- BLOCKED: koneksi DB test erpv3 tertolak.
- Produksi: TIDAK DISENTUH.
- Merge/deploy: TIDAK DILAKUKAN.
