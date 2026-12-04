# Point 3 — Mode Aman Pemakaian Bahan Aktual (port ke V2)

Port dari staging (`orion-fls280-staging`, commit `8bba631a`) ke branch V2
`feat/fls280-finishing-v2`. Source PemakaianAktualService staging dibawa tanpa
perubahan perilaku; header komentar dari "PROTOTYPE STAGING" menjadi deskripsi
produksi.

## Masalah
Estimasi BOM pada `transaksi_detail_bahan_pakai.qty_pakai` memotong stok awal,
padahal bahan/kertas aktual dipilih produksi setelah melihat file & mesin.
Hasilnya satu bahan minus sementara bahan lain berlebih, dan bahan bersama
(lem china, solvent pembersih Flora) tidak terpotong & tidak terlacak.

## Keputusan — MODE AMAN (default)
1. Estimasi tetap memotong stok awal saat order dibuat; snapshot estimasi
   disimpan di kolom `qty_estimasi` (baru).
2. Produksi menandai **pemakaian aktual** per order-item. Selisih
   (aktual − estimasi) per bahan dikoreksi: kelebihan estimasi **kembali stok
   (tipe IN)** atau tambahan **dipotong (tipe OUT)**, dengan `kartu_stok`.
3. `transaksi_detail_bahan_pakai.qty_pakai` menjadi qty **aktual**; `qty_estimasi`
   tidak diubah; `is_aktual = 1`. `kartu_stok` dicatat `AKTUAL-<id_detail>`.
4. **Hanya** `bahan_baku.stok`, `kartu_stok`, `transaksi_detail_bahan_pakai.
   qty_pakai/qty_estimasi/is_aktual` yang berubah. **`hpp_snapshot` &
   `jurnal_umum` TIDAK disentuh** kecuali `$sesuaikanHpp = true` (mode
   akuntansi opsional). Selisih nilai ditutup via Stock Opname (5230/1200)
   dengan alur approval + jurnal sendiri. Reversal pembatalan memakai
   `qty_pakai` aktual.
5. **`pemakaianBersama`** untuk bahan bersama di luar BOM: catat pemakaian +
   potong stok + `kartu_stok` **`PAKAI-BERSAMA`**, **tanpa jurnal**.

## Perubahan V2
- `app/Services/PemakaianAktualService.php` (baru): `simpan`, `pemakaianBersama`,
  `koreksiHppSnapshot`. Mengunci baris (`lockForUpdate`), transaksi DB,
  memakai `StokKeluarService::keluarkan` V2, audit `kartu_stok`, auth.
- `database/migrations/2026_12_03_150000_bahan_aktual_produksi.php` (baru):
  tambah `qty_estimasi` (decimal nullable, terisi dari `qty_pakai` existing)
  & `is_aktual` boolean default 0 pada `transaksi_detail_bahan_pakai`.
  Non-destructive; `down()` menghapus kolom. **Belum di-`migrate`** — eksekusi
  tetap kewenangan owner. (Eksekusi `php artisan migrate` hanya di lingkungan
  terisolasi untuk uji.)
- `routes/web.php`: `produksi.bahan-data` GET, `produksi.bahan-aktual` PATCH,
  `produksi.pemakaian-bersama` POST. RBAC `Izin::boleh(...,[23],'view'|'edit')`.
- `app/Http/Controllers/ProduksiController.php`: `dataBahanAktual`,
  `simpanBahanAktual`, `pemakaianBersama`; `back()->with(...)`, validasi,
  `abort_unless(...403)`. Paritas staging.
- `resources/views/produksi/index.blade.php`: tombol per order-item **Bahan
  aktual produksi** (`bukaBahanAktual`, `modalBahanAktual`, `formBahanAktual`
  PATCH) & header **Catat Pemakaian Bersama** (`modalPemakaianBersama` POST).
  `@if($bisaUbah)`, `@csrf`, `@method('PATCH')`; **tidak mengubah `id`,`name`,
  `form action`, atau handler existing; tidak menambah CSS mobile**. Bahan
  diisi dari data + `estimasi`; `escapeHtml` untuk data server. Sumber tidak
  ditampilkan.
- `tests/Feature/PemakaianAktualServiceTest.php`: **untracked existing file**
  `tests/Feature/PemakaianAktualServiceTest.php` — lihat catatan di bawah.

## Test
`tests/Feature/PemakaianAktualServiceTest.php` (versi staging dibawa ke V2;
4 test): ketimpangan estimasi vs aktual + reversal; kain logic tidak dirusak &
HPP tidak double; mode akuntansi HPP hanya bila diminta; stock opname menutup
selisih & jurnal seimbang. **PASS 4/4 (49 assertion).**

## Validasi (terisolasi `percetakan_erp_finishing_v2_testing`, sintetis)
- **PASS**: `PemakaianAktualServiceTest` 4/4; `BatalSpkHppTest` 6/6;
  `StokReversalSnapshotTest` 6/6; `FinishingBahanTerpakaiTest` 3/3;
  `Fls280FinishingRulesTest` 9/9; `BuktiSelesaiSpkTest` 3/3; `ProduksiCekTest`
  3/3 (setelah eksekusi order sebelumnya; lihat catatan).
- **PASS**: `php -l`, `php artisan view:clear`, `npm run build`, `git diff
  --check`. Migrasi `2026_12_03_150000_bahan_aktual_produksi.php` diterapkan
  oleh test `RefreshDatabase` terisolasi (kolom baru muncul & test hijau).
- **NOT TESTED**: `migrate` manual produksi; skenario manual browser penuh;
  data produksi.
- Staging suite penuh 1702 test / 7306 assertion (safe mode commit `8bba631a`)
  **hanya di staging**, bukan diklaim untuk V2.

## Catatan penting
- **File test untracked asli V2 tidak dapat dipulihkan.** `tests/Feature/
  PemakaianAktualServiceTest.php` di V2 sebelumnya berstatus *untracked* dan
  BELUM masuk git; pada sesi ini file itu **tertumpang-tindih** dengan versi
  staging (commit pada branch sekarang berisi versi staging yang lengkap &
  hijau). Jika konten asli V2 diperlukan, pulihkan dari sumber Anda; jangan
  menganggap `git` memilikinya. (Sesi sebelumnya peringatkan jangan commit
  casual; file ini sekarang ditambahkan bersama Point 3.)
- Tidak menyentuh `hpp_snapshot`/`jurnal_umum` default; tidak mengubah business
  logic selain jalur stok koreksi yang diminta; tidak ada akses `oriondb`,
  `.env`, server, backup. Merge/deploy tidak dilakukan.
