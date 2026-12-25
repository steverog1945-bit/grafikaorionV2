# Pembatalan Item Tertentu dalam Nota (Khusus Administrator) — V2

Tanggal: 25 Desember 2026
Branch: `feat/fls280-finishing-v2`
Status: selesai diuji di staging terisolasi lalu disalin ke V2 lokal; belum diuji browser/role nyata.

## Ringkasan

Menambahkan fitur Administrator untuk membatalkan **item tertentu** (atau semua
item) dalam satu nota penjualan yang itemnya sudah berstatus `Selesai`, tanpa
mengubah item lain yang tidak dipilih.

Perilaku utama:

- Route baru `POST /penjualan/{id}/batalkan-item` (`penjualan.batalkan-item`)
  dengan middleware `hanya.admin` dan pemeriksaan ulang
  `Izin::adalahAdmin()` di controller.
- Input wajib: `item_ids` (array/JSON string, minimal 1, integer) dan `alasan`
  (teks maks. 1000 karakter).
- Hanya item yang dipilih yang berubah menjadi `status_spk = 'Batal'`. Item
  lain (termasuk item `Selesai`) tidak tersentuh status, stok, HPP, maupun
  jurnalnya.
- Stok item terpilih dikembalikan selektif melalui
  `StokReversalService::kembalikan()` memakai baris asli item (snapshot
  `transaksi_detail_bahan_pakai` consume-once; fallback era lama).
- HPP item terpilih dikembalikan ke Persediaan
  (`AccountingService::postPembalikanHppItem`, Dr 1200 / Cr 5000) sebesar
  `hpp_snapshot` (atau nilai kartu stok era lama) hanya bila stok benar-benar
  dikembalikan.
- Pendapatan nota direkonsiliasi ke total baru melalui
  `AccountingService::sesuaikanTotalNota()` (bukan `reversePenjualan()` yang
  membalik seluruh nota).
- Total baru = jumlah subtotal item aktif dikurangi diskon nota. Bila semua
  item dibatalkan: total menjadi 0, nota menjadi `Dibatalkan` (status_order
  ikut `Dibatalkan`, alasan/tanggal/user pembatal dicatat), dan uang terbayar
  dikreditkan menjadi saldo deposit pelanggan melalui alur
  `kreditkanPembayaranNotaBatal` (jurnal `postKreditNotaBatal`).
- Pembatalan sebagian ditolak bila total baru lebih kecil dari uang yang sudah
  terbayar (gunakan void/retur pembayaran atau pilih seluruh item).
- Nota yang sudah `Dibatalkan`, item yang sudah `Batal`, item bukan milik nota,
  dan nota berstatus collecting `Sudah Diambil` ditolak. Transisi status SPK
  dan nota divalidasi `StatusTransitionGuard`.
- Seluruh proses dibungkus `DB::transaction()` dengan `lockForUpdate()` pada
  nota dan seluruh item, sehingga klik ganda/request paralel tidak membalik
  stok dan jurnal dua kali.
- Audit log dicatat untuk perubahan tiap item, nota, dan deposit.
- UI halaman detail nota: tombol "Batalkan Item Tertentu" hanya untuk
  Administrator (memakai `Izin::adalahAdmin`, bukan gate yang belum tentu ada),
  modal menampilkan daftar item nyata dari server dengan checkbox, item `Batal`
  dinonaktifkan, alasan wajib, kirim via `fetch` JSON dengan CSRF, lalu muat
  ulang halaman.

## File berubah

- `routes/web.php` — route `penjualan.batalkan-item`.
- `app/Http/Controllers/PenjualanController.php` — method
  `batalkanItemTertentu()`.
- `resources/views/penjualan/show.blade.php` — tombol & modal pembatalan item.
- `tests/Feature/BatalkanItemTertentuTest.php` — 11 tes fitur baru.

## Validasi

- `php -l app/Http/Controllers/PenjualanController.php`: PASS
- `php -l routes/web.php`: PASS
- `php -l tests/Feature/BatalkanItemTertentuTest.php`: PASS
- `git diff --check`: PASS
- Tes fitur di staging terisolasi (`batal-item-staging`, HEAD `0f11cd65`):
  `BatalkanItemTertentuTest`, `EditNotaSelisihTest`,
  `NotaBatalKreditPelangganTest`, `BatalSpkHppTest`,
  `TestDatabaseIsolationGuardTest` — **38 tes, 197 assertion, PASS**
- Tes yang sama di V2 lokal — **38 tes, 197 assertion, PASS**
- Database uji sintetis: `127.0.0.1:3307`, `percetakan_erp_v2maint_testing`
  (bukan database operasional, tanpa `.env`/`oriondb`).
- Uji browser/role nyata & screenshot: **NOT TESTED** (tidak tersedia runtime
  browser/role terisolasi pada sesi ini).
- Build Vite: tidak dijalankan (tidak ada perubahan aset JS/CSS; hanya Blade
  inline script dan PHP).
- Merge/deploy/produksi: **TIDAK DILAKUKAN**.

## Cakupan tes baru

1. Non-Administrator ditolak 403 meski punya izin menu penjualan.
2. Validasi `item_ids` dan `alasan`.
3. Item bukan milik nota ditolak.
4. Pembatalan sebagian: hanya item terpilih berubah `Batal`; item `Selesai`
   lain tetap utuh; stok, snapshot, total, status pembayaran, jurnal
   pendapatan/HPP, dan audit sesuai.
5. `item_ids` berupa string JSON tetap diterima.
6. Item yang sudah `Batal` ditolak tanpa reversal ganda.
7. Nota `Sudah Diambil` / sudah `Dibatalkan` ditolak.
8. Pembatalan sebagian ditolak bila total baru lebih kecil dari uang terbayar.
9. Semua item dibatalkan: nota `Dibatalkan`, stok penuh kembali, uang menjadi
   deposit, Piutang/Hutang Deposit/Pendapatan/HPP/Persediaan seimbang, klik
   ganda tidak menggandakan deposit/stok.
10. Klik ganda pembatalan sebagian tidak membalik stok dua kali.
11. Halaman detail admin menampilkan tombol dan data item nyata.

## Catatan

- Nota berstatus collecting `Sudah Diambil` sengaja ditolak untuk pembatalan
  item lewat fitur ini; gunakan proses retur manual.
- Tidak ada perubahan skema database maupun migrasi.
