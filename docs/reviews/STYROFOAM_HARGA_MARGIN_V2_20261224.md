# Harga Finishing Styrofoam FLS280 — Kenaikan ke Rp 65.000/m²

Tanggal: 24 Desember 2026
Branch: `feat/fls280-finishing-v2`
Status: perubahan lokal V2 siap; eksekusi migrasi di DB lokal oleh operator.

## Koreksi data awal (24 Des 2026)

Harga master Styrofoam di layar **Master Finishing lokal V2 adalah
Rp 40.000/m²** untuk baris "Styrofoam Mockup" (menu Produk & BOM → Finishing).
Angka **Rp 35.000/m² yang sempat dilaporkan bukan dari database master lokal**,
melainkan dari dokumen dan fixture tes di repo:

- `docs/reviews/MINIMUM_ORDER_MOCKUP_STYROFOAM.md` baris 17, 57, 62
- `docs/reviews/FINISHING_BAHAN_TERPAKAI.md` baris 69
- `docs/reviews/FLS280_FINISHING_RULES_PORTING_V2.md` baris 327–328
- `tests/Feature/FinishingBahanTerpakaiTest.php` baris 92–97 (fixture `harga_default => 35000`)
- `tests/Feature/MinimumLuasAkumulasiTest.php` baris 253 (`makeFinishing('Styrofoam Mockup', 35000)`)
- komentar migrasi `2026_11_21_100100_finishing_styrofoam_faktor.php` baris 16

Agen tidak membaca `.env`/database lokal secara langsung, sehingga analisis
pertama memakai angka dari dokumentasi/tes tersebut. Setelah dicek owner lewat
layar Master Finishing, data aktual lokal adalah **Rp 40.000/m²** dan migrasi
sudah disesuaikan untuk mengenali nilai lama **Rp 35.000 maupun Rp 40.000**.

## Temuan dengan harga lokal aktual Rp 40.000/m²

Dengan harga beli 1 lembar 100×200 cm = 2 m² Rp 65.000:

| Ukuran cetak | Luas | Harga jual lama @40.000 | Hasil potong nyata per lembar | Biaya bahan efektif | Margin kotor bahan |
|---|---:|---:|---:|---:|---:|
| 30×40 cm | 0,12 m² | Rp 4.800 | 15 pcs | Rp 4.333 | +9,7% |
| 60×40 cm | 0,24 m² | Rp 9.600 | 6 pcs | Rp 10.833 | **-12,8%** |
| 80×40 cm | 0,32 m² | Rp 12.800 | 5 pcs | Rp 13.000 | **-1,6%** |
| 100×50 cm | 0,50 m² | Rp 20.000 | 4 pcs | Rp 16.250 | +18,8% |

Catatan: HPP sistem memakai faktor 0,5 lembar/m² (menganggap sisa potongan
selalu terpakai ulang), sehingga HPP tercatat hanya Rp 32.500/m². Secara
fisik, sisa potongan tidak selalu bisa dipakai ulang untuk ukuran konsumen
berikutnya.

## Keputusan

Harga jual finishing Styrofoam dinaikkan dari **Rp 40.000/m² (atau Rp 35.000
bila masih ada) menjadi Rp 65.000/m²** melalui migrasi data
`database/migrations/2026_12_24_100000_naikkan_harga_finishing_styrofoam.php`.

Margin setelah kenaikan (terhadap biaya bahan nyata, sebelum upah potong/lem):

| Ukuran cetak | Harga jual baru @65.000 | Biaya bahan nyata | Margin kotor bahan |
|---|---:|---:|---:|
| 30×40 cm | Rp 7.800 | Rp 4.333 | 44,4% |
| 60×40 cm | Rp 15.600 | Rp 10.833 | 30,6% |
| 80×40 cm | Rp 20.800 | Rp 13.000 | 37,5% |
| 100×50 cm | Rp 32.500 | Rp 16.250 | 50,0% |

Terhadap HPP sistem (0,5 lembar/m² = Rp 32.500/m²), margin kotor tercatat 50%.

Migrasi hanya mengubah baris `finishing` dengan nama mengandung `styrofoam`
yang `harga_default`-nya masih Rp 35.000 atau Rp 40.000 (harga yang sudah
diedit manual tidak ditimpa). Harga lama disimpan di tabel backup
`styrofoam_harga_lama_20261224` untuk rollback. Tidak ada perubahan logika
hitung, route, model, controller, atau stok.

## Apakah tagihan sudah memperhitungkan banner yang digulung?

Perilaku kode saat ini (`PenjualanCheckoutService::validasiItems` dan
`tulisFinishingItem`):

1. **Ukuran cetak banner (p × l)**: finishing `luas` atau Styrofoam memakai
   `$qtyHitung = (p × l / 10.000) × qty` yang sama dengan baris banner.
   Jadi tagihan Styrofoam mengikuti ukuran banner yang diorder.
2. **Slobokan / lipatan gulung (`ubah_ukuran = 1`)**: ukuran `p`/`l` ditambah
   6 cm per sisi yang dipilih SEBELUM `$qtyHitung` dihitung. Artinya bila
   banner dislobokan/digulung tepinya, luas tagihan banner dan Styrofoam sama-sama
   memakai ukuran yang sudah diperbesar. (Lebihan 2,5 cm `ubah_ukuran = 0`
   hanya menambah bahan, tidak menambah tagihan.)
3. **Minimum order 1 m² FLS280 yang digulung ke item terbesar**: selisih
   minimum HANYA ditambahkan ke subtotal biaya cetak baris terbesar kelompok.
   `$qtyHitung` tetap luas aktual, jadi Styrofoam **tidak** ikut ditagih atas
   selisih minimum 1 m² tersebut.

Dengan kata lain: bila "banner yang digulung" berarti ukuran slobokan/lipatan
banner, perhitungan sudah ikut. Bila yang dimaksud adalah selisih minimum
order 1 m² yang digulung ke tagihan, Styrofoam tetap dihitung luas aktual.

## Tindak lanjut operator (wajib agar harga aktif di DB lokal)

Agen tidak menjalankan migrasi. Jalankan di lingkungan lokal/staging:

```
php artisan migrate --path=database/migrations/2026_12_24_100000_naikkan_harga_finishing_styrofoam.php
php artisan migrate --path=database/migrations/2026_12_24_100100_naikkan_harga_styrofoam_lokal_40rb.php
```

Atau cukup `php artisan migrate`. Migrasi kedua adalah pengaman bila versi
awal migrasi pertama sempat dijalankan sebelum diperluas (versi awal hanya
mengenali Rp 35.000, sehingga baris lokal Rp 40.000 belum naik).

Verifikasi:

```
php artisan tinker
>>> DB::table('finishing')->where('nama_finishing','like','%styrofoam%')->get(['id_finishing','nama_finishing','harga_default']);
```

Hasil harus `65000.00` untuk baris Styrofoam Mockup. Bila ada tier di
`finishing_harga` untuk finishing Styrofoam, tier tersebut tetap menimpa harga
default; ubah juga lewat menu Master Finishing → Harga Bertingkat per Qty.

## Validasi

- `php -l` migrasi: PASS
- `git diff --check`: PASS
- Eksekusi migrasi di DB lokal: NOT TESTED (tidak dijalankan agen sesuai aturan keselamatan)
- Perubahan UI/logika: tidak ada (khusus data harga master)
