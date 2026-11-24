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

Semua angka di tabel ini memakai **tarif master Rp 450/m** (nilai di migration
`2026_11_06_090000_potong_manual_a3.php`). Tarif yang benar-benar dipakai
adalah `finishing.harga_default`, jadi angka di lapangan mengikuti master.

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

### Angka yang teramati di lapangan: Rp 12.320

Operator melaporkan angka **Rp 12.320** untuk input yang sama. Ini konsisten
dengan geometri yang sudah benar dan tarif master **Rp 700/m**:

```
0,32 m/lembar x 55 = 17,6 m
17,6 m x Rp 700   = Rp 12.320
```

Jadi bukan sisa bug orientasi: kalau orientasi masih salah, hasilnya adalah
minimum charge Rp 2.000, bukan Rp 12.320. Selisih Rp 12.320 vs Rp 7.920
seluruhnya berasal dari `harga_default` di master finishing (700, bukan 450).

Cara memastikan di layar Input Pesanan (devtools console, tanpa menyentuh DB):

```js
const o = document.querySelector('#select_finishing option:checked');
console.log(o.dataset.harga, o.dataset.minimum);   // 700 2000 (dugaan)
console.log(kalkulasiGridLinearGrid(32, 48, 21, 29.7, 55, 700, 2000));
// -> { biaya: 12320, meter: 17.6, keping: 2, terisi: true }
```

`dataset.harga` adalah `harga_default` yang dikirim server lewat opsi
`<select>`; server memakai kolom yang sama, jadi angka layar dan angka
tersimpan tetap identik.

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

## Lampiran: apakah harga potong ini masuk akal? (analisis biaya, bukan keputusan tarif)

Singkatnya: **tarif per meter bukan angka yang salah; yang perlu dicek adalah
basis tagihannya**. Rumus hanya menghitung garis **antar keping** (1 garis 32 cm
per lembar), sementara operator tetap harus memangkas sisa media. Dengan tarif
master Rp 450/m hasilnya Rp 7.920 (murah). Dengan tarif master Rp 700/m yang
teramati di lapangan hasilnya Rp 12.320 - sudah berada di rentang wajar.

### Perbandingan dasar hitung (kasus AC210 ini)

| Dasar tagihan | Meter | x Rp 450 | x Rp 700 | x Rp 300 |
|---|---:|---:|---:|---:|
| Garis antar keping (dipakai sekarang) | 17,6 m | Rp 7.920 | **Rp 12.320** | Rp 5.280 |
| Seluruh langkah pisau, termasuk trim | 58,3 m | Rp 26.235 | Rp 40.810 | Rp 17.490 |

Rincian 58,3 m: per lembar ada 2 garis pemisah 32 cm (pemisah 21+21 dan buang
sisa 6 cm) + 1 garis trim 32 -> 29,7 cm sepanjang 42 cm = 1,06 m; x 55 =
58,3 m. Selisihnya bukan bug baru, tapi memang keputusan tarif lama.

### Patokan biaya tenaga (estimasi, bukan harga pasar)

Asumsi upah operator produksi Rp 5-6 jt/bulan, 22 hari x 8 jam, ditambah
BPJS/overhead ~30% -> **Rp 620-730 per menit efektif**. Untuk 55 lembar
dengan guillotine: tumpuk 5-15 lembar, 2 garis pemisah + 1 trim + merapikan
=> **~12 menit** (most optimistic, stack bagus) sampai **~21 menit** (potong
satuan). Biaya tenaga + alat = **Rp 8.400-14.700**, dengan margin 20% =>
**Rp 10.000-18.000** untuk 55 lembar.

Jadi Rp 7.920 (Rp 144/lembar, Rp 72/keping) berada di bawah atau di batas
bawah. Rp 12.320 (Rp 224/lembar, Rp 112/keping) sudah masuk rentang wajar
untuk order dengan stacking rapi, dan masih terbilang hemat untuk potong
satuan yang butuh penanganan lebih lama.

### Rentang yang disarankan

| Item | Terlalu murah | Rentang wajar | Mulai mahal |
|---|---:|---:|---:|
| Tarif per meter, **basis seluruh pisau** | < Rp 150/m | **Rp 200-350/m** | > Rp 500/m |
| Tarif per meter, **basis antar keping** (sekarang) | < Rp 400/m | **Rp 550-1.000/m** | > Rp 1.300/m |
| Minimum charge per item finishing | Rp 2.000 | **Rp 5.000-10.000** | > Rp 20.000 |
| Total untuk 55 lembar AC210 2-up | < Rp 8.000 | **Rp 12.000-18.000** | > Rp 25.000 |
| Per lembar A3 2-up | < Rp 100 | **Rp 220-330** | > Rp 500 |

Rekomendasi praktis, pilih SATU (jangan keduanya):

- **Opsi A - basis diperbaiki dulu.** Hitung seluruh garis pisau termasuk trim,
  tarif turun ke Rp 300/m, minimum Rp 5.000. Kasus ini -> ~Rp 17.500.
  Lebih adil untuk order dengan banyak sisa potongan, tapi butuh perubahan
  rumus lagi dan keputusan owner soal dasar tagihan.
- **Opsi B - ubah master saja (paling cepat).** Basis tetap seperti sekarang.
  Bila master masih Rp 450/m, naikkan `harga_default` ke **Rp 700-800/m** dan
  `minimum_charge` 2.000 -> **Rp 7.500**. Kasus ini -> Rp 12.320-14.080.
  Bila master sudah Rp 700/m (angka yang teramati), **tidak ada yang perlu
  diubah**: Rp 12.320 sudah berada di rentang wajar, dan menaikkan minimum
  charge saja yang berguna untuk order kecil. Cukup edit lewat Master
  Finishing; tidak ada perubahan kode.

Angka di atas adalah hitungan biaya tenaga + overhead, bukan hasil riset
harga kompetitor. Owner perlu mencocokkan dengan UMR setempat dan margin
yang diinginkan. Saya **tidak mengubah master finishing** - itu data bisnis
dan butuh instruksi/akses operator.
