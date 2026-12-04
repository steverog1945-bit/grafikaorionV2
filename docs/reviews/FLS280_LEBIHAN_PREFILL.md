# FLS280 Finishing "Lebihan" — prefill dari deskripsi berkas

## Masalah
Deskripsi berkas kasir umumnya ditulis pendek: `100x50 lebihan`. Finishing
**Mata Ayam Pojok (Standar)** (FLS280) tetap otomatis masuk (`otomatis_kelompok`
= `FLS280`, `qty_otomatis_per_unit` = 4) — dan itu memang aturan standar — tapi
**Lebihan 2,5 cm** (margin bahan 2,5 cm keliling, `ubah_ukuran` = 0, tanpa biaya
jasa) TIDAK ikut terisi. Sebelumnya sistem tidak membaca kata kunci dari
deskripsi berkas sama sekali, dan `RekonsiliasiNotaService` hanya mengenal nama
resmi master `Lebihan 2,5 cm`, bukan sebutan pendek `lebihan`. Akibatnya hard
block "berkas menyebut pekerjaan yang belum ditagih" tidak pernah menyala untuk
`lebihan`, dan operator harus menambahkan finishing lebihan secara manual tiap
kali.

## Keputusan (owner 2026-12-04)
Finishing **diisi dulu dari deskripsi berkas**: bila nama berkas/deskripsi
menyebut `lebihan`, pilih `Lebihan 2,5 cm` lebih dulu. Pilihan **tidak pernah
ditimpa**, dan prefill ini **tidak mengubah** penyuntikan Mata Ayam Standar
(`otomatis_kelompok`, 4 pojok) di server; `Lebihan` dan `Mata Ayam` dapat
berdampingan. Penagihan tidak berubah: `Lebihan 2,5 cm` tetap `harga_default` 0,
`ubah_ukuran` 0 (hanya menambah bahan, tidak menambah ukuran tagihan). Kasir
tetap wajib memastikan dan menambah ke daftar finishing.

## Perubahan
### Backend — alias rekonsiliasi (migrasi data, idempoten)
- `database/migrations/2026_12_04_090000_fls280_finishing_alias_lebihan.php`
  (baru): menambah baris `finishing_alias` **`lebihan` → `Lebihan 2,5 cm`**.
  Idempoten; **no-op** bila master `Lebihan 2,5 cm` belum ada; `down()` membuang
  hanya baris alias ini. Tidak menyentuh master finishing/transaksi. (Eksekusi
  `php artisan migrate` tetap kewenangan operator/owner.)
- `database/seeders/Fls280FinishingSeeder.php`: saat master FLS280 di-seed,
  alias `lebihan` ikut dipasang bila belum ada (menutup urutan migrate-then-
  seed pada instalasi baru). Tidak ada perubahan `nama_finishing`/`id`/data.
- Tidak ada perubahan `PenjualanCheckoutService`, `RekonsiliasiNotaService`,
  business logic, kalkulasi harga, route, RBAC, API.

### Frontend — prefill finishing (`resources/views/penjualan/create.blade.php`)
- `temuanRekonsiliasiJs()` (yang sudah ada) **dipakai ulang**: kamus sama
  (`KAMUS_REKONSILIASI`, termasuk alias `lebihan`), batas kata sama, penjaga
  negasi ("tanpa/sisa/bekas/lama"), tergabung, subsumsi sama.
- `finishingIdDariDeskripsi(teks)` (baru): menemukan **satu** finishing yang
  disebut deskripsi dan **tersedia** (opsi tak `hidden`, kategori produk aktif)
  & belum ditagih; urutan kemunculan di teks menang bila lebih dari satu
  temuan. Hanya `sel.options`, **tidak menambah id**.
- `isiFinishingDariDeskripsi()` (baru): hanya mengisi dropdown bila
  `#select_finishing` **masih kosong**; men-set value + memanggil
  `onFinishingChange()` (yang memanggil `hitungSubtotal`), lalu toast ringan.
  **Tidak pernah menimpa** pilihan operator. **Dilewati saat mode EDIT**
  (`editIndex !== null`).
- Trigger: event `change` pada `#nama_file`; panggilan setelah produk dipilih
  (`getDetailProduk`, setelah `filterFinishingByKategori` agar hanya opsi
  terlihat yang dipertimbangkan); `isiNamaFileOtomatis` kini memancarkan
  `change` supaya nama berkas dari unggahan ikut memicu prefill walau kasir
  tidak menyunting kolom manual. **Tidak ada perubahan `id`, `name`, `form
  action`, atau handler existing**; tidak ada perubahan CSS.
- Prefill memanfaatkan jalur existing "Finishing yang sudah dipilih di baris
  isian tapi belum ditekan Tambah Finishing ikut dimasukkan otomatis" di
  `tambahKeKeranjang`, sehingga **hard block rekonsiliasi** tidak menyergap
  item yang sebenarnya sudah sesuai deskripsi.

## Contoh
`nama_file = "100x50 lebihan"` pada produk FLS280 + Flora Outdoor → dropdown
finishing terisi `Lebihan 2,5 cm`; `Mata Ayam Pojok (Standar)` 4 pcs tetap
ditambahkan server-side saat nota disimpan. `tanpa lebihan` tidak memicu.
Item yang sedang di-edit keranjang tidak di-suntik finishing baru.

## Test (`tests/Feature/LebihanAliasRekonsiliasiTest.php`, baru)
`100x50 lebihan` dikenali; batas kata; sudah-tertagih; negasi `tanpa lebihan`;
dua temuan tidak saling menutup; migrasi idempoten; no-op tanpa master. 7 test.

## Validasi (lingkungan uji terisolasi `percetakan_erp_finishing_v2_testing`, DB sintetis)
- **PASS**: `LebihanAliasRekonsiliasiTest` 7/7 (10 assertion).
- **PASS**: `Fls280FinishingRulesTest` 9/9; `PenjualanGantiPelangganTest` 6/6;
  `PenjualanSusulanModeTest` 18/18; `EditNotaSelisihTest` 12/12;
  `NotaHargaTerkunciTest` 5/5; `FormKonsumenDanSkripTest` 6/6;
  `KeranjangQtyGateTest`, `KeranjangHapusGateTest`, `PotongManualFrontendGateTest`;
  `BatalSpkHppTest` 6/6; `StokReversalSnapshotTest` 6/6.
- **PASS**: `node --check` pada potongan JS baru; `php -l` file PHP;
  `git diff --check`; `npm run build` ✓.
- **NOT TESTED**: klik manual browser penuh pada halaman Penjualan di browser
  nyata (tidak ada browser di sesi ini); perilaku terhadap data produksi.
- Penagihan aktual tetap dihitung server; prefill hanya memilih opsi existing.

## Batas
Tidak menjalankan `php artisan migrate` (kewenangan owner). Tidak menyentuh
DB produksi `oriondb`, `.env`, atau server. Tidak mengubah business logic
penagihan, jurnal, stok, RBAC, route, atau desain desktop. Tidak mengubah
`id`, `name`, `form action`, atau JS existing. Merge/deploy tidak dilakukan.
