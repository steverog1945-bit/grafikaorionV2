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
- `app/Services/PemakaianAktualService.php` (baru): **hanya** `simpan` dan
  `pemakaianBersama`. Tidak ada method `koreksiHppSnapshot` — penyesuaian
  `hpp_snapshot` dikerjakan inline di dalam `simpan()` dan hanya bila
  `$sesuaikanHpp = true`. Mengunci baris (`lockForUpdate`), transaksi DB,
  memakai `StokKeluarService::keluarkan` V2, audit `kartu_stok`, auth.
- `database/migrations/2026_12_03_150000_bahan_aktual_produksi.php` (baru):
  tambah `qty_estimasi` (decimal **nullable**, **tidak di-backfill** oleh
  migrasi) & `is_aktual` boolean default 0 pada `transaksi_detail_bahan_pakai`.
  `qty_estimasi` terisi **lazily** saat koreksi pertama `simpan()` dari nilai
  `qty_estimasi ?? qty_pakai`; baris yang belum pernah dikoreksi tetap `NULL`
  dan `qty_pakai`-nya masih berisi estimasi. Non-destructive; `down()`
  menghapus kolom. **Belum di-`migrate`** — eksekusi tetap kewenangan owner.
  (Eksekusi `php artisan migrate` hanya di lingkungan terisolasi untuk uji.)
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

## Audit ulang 2026-12-05 (HEAD `86298122`)
Audit source (bukan hanya laporan) terhadap service, controller, route,
migrasi, Blade, dan test. Hasil: **implementasi sesuai mode aman**, dengan
koreksi dokumentasi berikut.

### Terverifikasi PASS
- **Invarian mode aman**: `simpan()` menulis hanya `bahan_baku.stok`,
  `kartu_stok`, dan `transaksi_detail_bahan_pakai.qty_pakai/qty_estimasi/
  is_aktual`. `hpp_snapshot` di-update **hanya** di cabang
  `if ($sesuaikanHpp && ...)`; service tidak pernah memanggil
  `AccountingService`/menulis `jurnal_umum`. `AuditLogger` menulis
  `audit_logs` (jejak audit, bukan jurnal).
- **Pemanggil produksi**: satu-satunya pemanggil `simpan()` di app adalah
  `ProduksiController::simpanBahanAktual` dan **tidak** meneruskan
  `$sesuaikanHpp` (default `false`). Jadi dari UI selalu mode aman.
- **`pemakaianBersama()`**: hanya lewat `StokKeluarService::keluarkan`
  (potong `bahan_baku.stok` + `kartu_stok` `PAKAI-BERSAMA[-nota]`), tanpa
  jurnal/HPP. Tidak menulis `transaksi_detail_bahan_pakai`.
- **Reversal**: `StokReversalService` membaca `qty_pakai` (kini aktual) dari
  snapshot dan menghapus snapshot (consume-once); test membuktikan stok
  kembali sebesar aktual tanpa dobel.
- **RBAC/route**: route berada di grup `auth + menu.access + throttle.write`;
  controller memakai `Izin::boleh(..., [23], 'view'|'edit')` dan
  `abort_unless(..., 403)`.
- **UI**: tombol bahan aktual hanya untuk item non-`Selesai`/`Batal` dan
  `$bisaUbah`; form PATCH ke `produksi/{id}/bahan-aktual`, modal pemakaian
  bersama POST; tidak mengubah `id`/`name`/action/handler existing.
- **Migrasi**: menambah dua kolom dengan guard `Schema::hasColumn`; urutan
  timestamp (`2026_12_03_150000`) setelah tabel dasar
  (`2026_10_14_100000`). Diterapkan pada DB uji lewat `RefreshDatabase`.
- **Test** pada HEAD ini (DB uji terisolasi): `PemakaianAktualServiceTest`
  4/4 (49), `StokReversalSnapshotTest` 6/6 (20), `BatalSpkHppTest` 6/6 (34),
  `FinishingBahanTerpakaiTest` 3/3 (22); `php -l` bersih.

### Koreksi dokumentasi (sudah diperbaiki di atas)
1. Laporan lama menyebut method `koreksiHppSnapshot`; **method itu tidak ada**.
   Penyesuaian HPP inline di `simpan()` bila `$sesuaikanHpp=true`.
2. Laporan lama menyebut `qty_estimasi` "terisi dari `qty_pakai` existing";
   **migrasi tidak melakukan backfill**. Nilai terisi lazy saat koreksi
   pertama. Secara fungsi tidak bermasalah karena `simpan()` memakai
   `qty_estimasi ?? qty_pakai` dan UI memulai dari `qty_pakai`.

### Catatan risiko (bukan pelanggaran mode aman)
- Menghapus sebuah baris di modal = qty aktual 0 untuk bahan itu, sehingga
  seluruh estimasi bahan tersebut dikembalikan ke stok. Perilaku ini konsisten
  dengan "aktual 0", tetapi operator perlu tahu efeknya.
- `pemakaianBersama()` mencatat `kartu_stok.created_by` lewat
  `Auth::id()` di `StokKeluarService`; argumen `$idUser` hanya dipakai untuk
  audit log. Di controller keduanya sama; tidak berdampak.
- `qty_estimasi` `NULL` pada baris yang belum dikoreksi adalah keadaan yang
  benar (belum ada koreksi), bukan data hilang.
- `migrate` produksi tetap **belum** dijalankan dan menjadi kewenangan owner.
  Verifikasi data nyata/nota produksi tetap **NOT TESTED** (tidak ada akses
  `oriondb`/`.env`).

## Uji silang staging 2026-12-05
Staging acuan: `C:\Users\User\AppData\Local\Temp\opencode\orion-fls280-staging`
HEAD `fade139d`; implementasi Point 3 ada di commit `8bba631a`.

### Paritas source
Dibandingkan langsung staging HEAD vs V2 HEAD:
- `app/Services/PemakaianAktualService.php`: **logika identik**; beda hanya
  komentar header (staging "PROTOTYPE STAGING"/"HANYA untuk staging" vs V2
  deskripsi produksi).
- `database/migrations/2026_12_03_150000_bahan_aktual_produksi.php`: **identik**
  selain komentar header.
- `tests/Feature/PemakaianAktualServiceTest.php`: **identik** selain komentar
  header (ditambah catatan DB sintetis).
- `ProduksiController` (`simpanBahanAktual`, `pemakaianBersama`,
  `dataBahanAktual`): **logika identik**; V2 hanya memakai `DB::` yang sudah
  di-import (staging memakai FQCN) dan komentar yang lebih jelas.
- `routes/web.php`: tiga route sama persis (beda nomor baris karena komentar).

### Hasil test staging (DB sintetis terpisah `percetakan_erp_staging_testing`, 127.0.0.1:3307)
- `PemakaianAktualServiceTest` **OK 4/4 (49)**
- `KasSesiTest` **OK 7/7 (50)**
- `Tahap3OutdoorMinTest` **OK 10/10 (56)**

### Temuan yang diport ke V2 (test saja)
`tests/Feature/KasSesiTest.php` helper `bayar()` di staging (commit Point 3)
menambahkan `status_order => 'Diterima Kasir'`. Tanpa itu, nota historis uji
masuk hitungan "Antrean Baru" dan pagar `simpanClosing()` menolak closing —
inilah penyebab satu kegagalan `KasSesiTest` di V2 yang sebelumnya dilaporkan
"bukan regresi". Setelah diport: **V2 `KasSesiTest` OK 7/7 (50)**.
**Tidak ada perubahan kode aplikasi/business logic.**

### Divergensi di luar Point 3 (belum diubah)
`tests/Feature/Tahap3OutdoorMinTest.php`: staging sudah memakai perilaku
minimum order **digulung ke baris** (paritas erpV3), sedangkan V2 masih
mengharapkan **hard-block 422** untuk satu item di bawah minimum. Ini
keputusan bisnis terpisah, bukan Point 3, dan **tidak** diubah tanpa
instruksi owner.

### Kesimpulan
Point 3 **tidak memerlukan perubahan fungsional**. Yang perlu diubah hanyalah
data uji `KasSesiTest` (sudah diport) agar suite V2 jujur hijau.
