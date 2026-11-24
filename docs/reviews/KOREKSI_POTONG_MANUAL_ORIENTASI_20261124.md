# Koreksi Potong Manual: Orientasi Keping (24 November 2026)

Status: PASS (unit + JS murni). Belum diuji di browser/nota sungguhan.

## Masalah yang dilaporkan

Input 55 lembar AC210, 1 lembar berisi 2 keping 21 x 29,7 cm (lembar 32 x 48 cm),
finishing **Potong Manual A3**. Biaya yang keluar hanya **Rp 2.000** (minimum
charge), padahal seharusnya **Rp 7.920**.

## Akar masalah

`HargaService::hitungBiayaFinishingLinearGrid()` dan salinan layarnya
(`kalkulasiGridLinearGrid()` di `resources/views/penjualan/create.blade.php`)
hanya menghitung **satu orientasi** keping:

```
kolom = floor(lebar_media / lebar_potong)
baris = floor(tinggi_media / tinggi_potong)
```

Untuk media 32 x 48 cm dengan keping 21 x 29,7 cm hasilnya `1 x 1 = 1 keping`,
0 garis potong, lalu dinaikkan ke minimum charge Rp 2.000. Secara fisik lembar
itu muat **2 keping** (21+21 = 42 <= 48) sehingga ada 1 garis potong 32 cm.

Urutan input menentukan hasil: media 32x48 dengan keping 21x29,7 dianggap 1
keping, sedangkan media 48x32 dengan keping yang sama dianggap 2 keping. Pekerjaan
fisik yang sama bisa beda harga 4x hanya karena lebar/tinggi ditukar.

`KEPING_ROLL` sudah lebih dulu memakai pola `max(orientasi A, orientasi B)`;
`LINEAR_GRID` belum.

## Perbaikan

1. `app/Services/HargaService.php`
   - `gridLinearTerbaik()` baru: menguji dua orientasi keping (sesuai input dan
     diputar 90 derajat), memilih **keping terbanyak**, lalu **meter potong
     terpendek** bila jumlah keping sama.
   - `biayaFinishingLinearGrid()` baru: inti rumus tanpa akses database, menerima
     tarif dan minimum charge sebagai parameter (mudah diuji unit).
   - `hitungBiayaFinishingLinearGrid()` sekarang hanya membaca master finishing
     lalu mendelegasikan ke dua method di atas. Perilaku untuk keping persegi
     (mis. 10x10) tidak berubah.
2. `resources/views/penjualan/create.blade.php`
   - `kalkulasiGridLinearGrid()` memakai aturan dua orientasi yang sama, supaya
     angka sebelum simpan identik dengan server.
   - Teks panel menjelaskan orientasi otomatis.
3. `tests/Unit/PotongManualGridTest.php` (baru): 9 test, 26 assertion.
4. `tests/js/potong-manual-gate.mjs`: 4 kasus regresi 32x48 / 2 keping.

## Angka sebelum vs sesudah

| Input | Sebelum | Sesudah |
|---|---|---|
| 32x48, keping 21x29,7, qty 55 | Rp 2.000 (1 keping) | **Rp 7.920** (2 keping) |
| 48x32, keping 21x29,7, qty 55 | Rp 7.920 | Rp 7.920 |
| 32x48, keping 29,7x21, qty 55 | Rp 7.920 | Rp 7.920 |
| 30x30, keping 20x20, qty 55 | Rp 2.000 | Rp 2.000 (memang 1 keping) |
| 150x40, keping 10x10, qty 3 | Rp 13.635 | Rp 13.635 (tidak berubah) |

Rincian 2 keping: 1 garis potong x 32 cm = 0,32 m/lembar; 0,32 x 55 = 17,6 m;
17,6 x Rp 450 = Rp 7.920. Minimum charge Rp 2.000 tidak berlaku karena hasil
rumus lebih tinggi.

## Bukti uji

```
php vendor/phpunit/phpunit/phpunit --filter PotongManualGridTest --no-coverage
=> OK, Tests: 9, Assertions: 26

node tests/js/potong-manual-gate.mjs
=> HASIL: PASS (23 pemeriksaan, termasuk 4 kasus 2-up)
```

Tidak ada akses database aplikasi, `.env`, atau produksi. Test PHP murni memakai
`PHPUnit\Framework\TestCase` tanpa boot Laravel; test JS mengekstrak fungsi dari
blade dan menjalankannya di Node.

## Batasan / belum dikerjakan

- Rumus tetap hanya menghitung garis potong **antar keping**, belum menghitung
  potongan trim (32 -> 29,7 cm) dan pemisahan sisa 6 cm. Bila dasar penagihan
  adalah seluruh langkah pisau, biaya fisik ±1,07 m/lembar (±Rp 26.500 untuk 55
  lembar). Ini keputusan tarif owner, belum diubah.
- Belum diuji lewat browser/nota sungguhan; perlu smoke test operator di staging.
- `transaksi_detail_finishing` pada nota lama yang sudah tersimpan tidak dihitung
  ulang otomatis. Biaya lama tetap seperti saat disimpan.

## Rollback

Kembalikan dua file sumber (`HargaService.php`, `create.blade.php`) ke commit
sebelum ini; test baru boleh dihapus. Tidak ada perubahan skema/data.
