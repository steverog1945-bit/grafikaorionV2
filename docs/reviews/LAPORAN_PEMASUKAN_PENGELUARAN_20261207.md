# Laporan Pemasukan + Laporan Pengeluaran

Tanggal: 7 Desember 2026
Branch: `feat/fls280-finishing-v2`
Lingkungan uji: MariaDB 10.4.32 port **3307**, `percetakan_erp_audit_fix_testing`
(sintetis). Tidak menyentuh `oriondb`, `.env`, atau `C:\xampp\htdocs\grafikaorion`.

## Permintaan

Di menu **Laporan**, tambahkan:
1. **Laporan Pemasukan**, terpisah antara:
   - **Cash**
   - **Transfer + QRIS** (digabung jadi satu)
   - **Debit** (terpisah)
2. **Laporan Pengeluaran**, **hanya pengeluaran kas tak terduga**;
   tidak termasuk **setoran / pengurangan laci saat closing**.

## Pemilihan sumber data (sesuai audit kode + migration)

### Pemasukan
- Sumber `pembayaran_riwayat` join `transaksi`. Pembayaran per nota bisa
  berisi beberapa baris (DP + pelunasan, campuran metode); `nominal`
  per baris yang dijumlahkan, **bukan** `nominal + uang_diterima`.
- `nominal` = pembayaran nyata. `uang_diterima` / `kembalian` tidak dihitung
  ulang. `transaksi.total_bayar` bukan pemasukan kasir; diskon tidak
  dikurangi lagi.
- Filter rentang pada `pembayaran_riwayat.tgl_bayar`, inklusif
  `tgl_dari`,`tgl_sampai`. `RentangTanggal` memvalidasi format, swap
  awal/akhir, clamp masa depan, batas 366 hari; default hari ini.
- Filter `pembayaran_riwayat.voided_at IS NULL`. Baris `Dibatalkan`
  (`transaksi.status_nota`) dikecualikan. Baris `kas_manual`, `kas_harian`,
  `kas_kecil`, `konsumen_deposit`, `jersey_order_payments`, `PembelianBahan`
  tidak ikut.
- Kategori (nilai `metode` di produksi): **Cash = `Tunai`**; **Transfer +
  QRIS = `Transfer` + `QRIS BRI`** (Transfer Bank + QRIS BRI satu kategori;
  UI memanggil pilihan `Transfer / QRIS`; `QRIS BRI` khusus merchant BRI;
  tidak ada `QRIS` kasir lain); **Debit = `Debit`** terpisah; **`Deposit`
  dikecualikan** (melunasi nota dari saldo deposit konsumen, bukan pemasukan
  baru; setoran deposit dilacak `konsumen_deposit`, bukan
  `pembayaran_riwayat`). Tidak ada kategori `kartu_debit`, `kartu_kredit`,
  `e-wallet`, `mixed`, `gabungan`, `cash` di kasir.
- `QRIS BRI` + `Transfer` digabung agar sejalan `total_transfer_masuk`
  kasir/Laporan Kas, hanya kini QRIS dipisah dari kategori Cash/Debit per
  scope; keduanya belum terpisah kas kasir lainnya. Jurnal akuntansi
  `AccountingService::postPembayaran` memakai Kas `1000` untuk `Tunai`,
  Bank `1010` untuk semua non-tunai non-deposit; scope laporan permintaan
  adalah metode, bukan rekening.
- Rekap per hari `DATE(tgl_bayar)` + `SUM`. Totals dihitung dari query
  yang sama sebelum tampilan; baris kosong. Batal pembayaran via
  `KoreksiPembayaranService` (`voided_at`, reversal, penggantian) tidak
  dihitung baris void; baris pengganti aktif terhitung.

### Pengeluaran
- Source `kas_manual` status `Keluar`, **hanya baris Kas Tidak Terduga**
  dari `KasirController::storeKasManual`; penanda jurnal positif
  `jurnal_umum.no_referensi = CONCAT('KAS-MANUAL-', kas_manual.id_kas_manual)`
  (`AccountingService::postKasManual('KAS-MANUAL-'.$id,...,'Keluar')`:
  Dr `5100 Biaya Lain-lain` / Cr `1000 Kas`; jurnal `4200` + kas_manual
  Masuk bukan scope). Tidak ada kategori terpisah di `kas_manual`; jenis
  pengeluaran hanya teks `keterangan`. Route kas masuk/keluar kasir
  `kasir.kas-manual.store`.
- Filter rentang pada `kas_manual.waktu`. Nominal positif `Keluar`.
- **Dikecualikan tegas:**
  - `kas_manual Keluar` untuk **setoran** `jumlah_disetor` saat
    `KasirController::simpanClosing` `Tidak Rolling`: baris `keterangan`
    `Setoran closing (modal laci) ke akun ...`, `KAS-SETORAN-{id}`,
    `postSetoranKasLaci` Dr `akun_tujuan` / Cr `1000 Kas`; bukan
    pengeluaran. `status_rolling=Rolling` tidak menyisipkan baris ini;
    `jumlah_disetor=0`. `sisa_modal_laci`, `akun_tujuan`, `saldo_fisik`,
    `saldo_akhir`, `saldo_awal` bukan pengeluaran.
  - **Pengurangan laci** `kas_harian.selisih < 0` (kas kurang): jurnal
    `KAS-SELISIH-*` Dr `5100 Biaya Lain-lain` / Cr `1000 Kas`. Tidak
    muncul di `kas_manual`. `kas_manual Keluar` lain (`KonsumenDeposit`
    `Pengembalian`, `KasKecilService`, `PembayaranHutang`, saldo laci
    lain, sumber `sumber='jersey'` `kas_kecil`, dsb.) tidak ikut karena
    tidak punya `KAS-MANUAL-{id}`. Pola `Setoran closing%`, `Setoran
    modal laci`, `Setoran deposit`, `Pengembalian deposit`, `kas_manual
    Masuk`, **Kas Kecil `kas_kecil Keluar`**, **Pembelian Bahan Cash /
    Tempo + `pembayaran_hutang`**, **kas kurang** sengaja di luar.
  - Kas kas tak terduga `Keluar` yang jurnal `KAS-MANUAL-*` mungkin
    dibalik `reverseByReferensi` tidak ada di alur UI Kas Tidak Terduga;
    tidak menambah reversal pengeluaran terpisah.
- **Kas Kecil** `kas_kecil` `Keluar`, **Pengeluaran `KasManual` setoran
  laci**, **Pembayaran Hutang**, **`kas_harian` kas kurang**, **Kas
  Pengeluaran kasir** `KasirController::storeKasManual` hanya kas tak
  terduga sesuai scope. `kas_manual Keluar` biasa yang diinput kasir
  dengan `keterangan` bebas tetap dihitung karena memang Kas Tidak
  Terduga; hanya pola khusus di atas yang dikecualikan.

### Scope mapping terhadap penggunaan nama di repo
`kas_awal`=`saldo_awal`, `kas_akhir`=`saldo_akhir` + `saldo_fisik`,
`kas keluar`=`kas_manual Keluar`, `kas pengurangan`=`kas_manual Keluar`,
`kas kurang`=`selisih<0`, `kas lebih`=`selisih>0`, `kas beda`=`selisih`,
`setoran`=`kas_manual Keluar` setoran + `jumlah_disetor`, `penyesuaian
laci`=`saldo_fisik` vs `saldo_akhir` + `selisih`, `kas_tambahan`=
`kas_manual Masuk`, `kas_kasir`=`kasir`, `KasSesi`=`kas_harian`,
`kas_session_id`=`kas_manual.id_kas`. **Kas Tidak Terduga**, **Kas Tak
Terduga** naming confirmed. Kas Kecil terpisah; `kas_sesi` tabel dropped.

## Implementasi

| Berkas | Perubahan |
| --- | --- |
| `app/Http/Controllers/LaporanController.php` | `pemasukan()` + `pengeluaran()`; reuse `RentangTanggal`, `perHalamanLaporan`, `DB`. |
| `routes/web.php` | GET `/laporan/pemasukan` name `laporan.pemasukan`; GET `/laporan/pengeluaran` name `laporan.pengeluaran`; `menu.access`, `auth`, `throttle.write`. |
| `resources/views/laporan/pemasukan.blade.php` (baru) | Filter `tgl_dari`,`tgl_sampai`, kartu Cash / Transfer + QRIS / Debit / Total, rekap per hari, total, print `x-laporan`, `print-report-header/footer`, `cetakLaporanPenuh`. |
| `resources/views/laporan/pengeluaran.blade.php` (baru) | Filter periode, total + jumlah baris, tabel `waktu/keterangan/nama_user/nominal`, pagination, print `x-laporan`, `Cetak`. |
| `resources/views/layouts/app.blade.php` | Menu Laporan klasik + `$grpLaporanVisible` + `$grpLaporanAktif`; `$cekAkses(68)`, `$cekAkses(69)`. |
| `resources/views/layouts/_premium-bar.blade.php` | Premium menu Laporan + `izin`. |
| `config/menu_access.php` | `laporan/pemasukan => [68]`, `laporan/pengeluaran => [69]`. |
| `database/migrations/2026_12_07_180000_add_laporan_pemasukan_pengeluaran_menus.php` (baru) | `insertOrIgnore` `menus` id 68 `Laporan Pemasukan` url `laporan/pemasukan`, id 69 `Laporan Pengeluaran` url `laporan/pengeluaran`, `parent_id=0`, `role_permissions` Administrator `can_view`. `down()`. |
| `tests/Feature/LaporanPemasukanPengeluaranTest.php` (baru) | 6 test, 40 assertion. |

### Laporan / print convention reused
`x-page-header`, `x-slot`, `x-card`, `x-button`, `x-form.input`, `x-table`,
`x-laporan.print-table`, `x-laporan.resume-table`, `partials.print-report-header`,
`partials.print-report-footer`, `partials.print-report-table`, `Rp
number_format(...,0,',','.')`, print `@media print`, `.no-print`,
`.hidden print:block`, `print=1` `cetakLaporanPenuh`. **No mobile CSS
changes. Desktop structure reused; nothing <768px touched. No route/model
business logic changed.**

### RBAC
CheckMenuAccess numeric `id_menu`; `menu_access.rules` longest-prefix;
`Izin::menuTerlihat` + `Izin::bolehPath`; Administrator bypass; new menu
grant Administrator only by migration; others need Setting Akses `id_menu`
68/69 `can_view`. Menus table registration migration, not runtime `menus`
edit. `roles_baca_saja`, `GerbangLaporanClosing` tidak berlaku (scope
baru, tidak mengganti `Laporan Kas`); `laporan.kas.gerbang` tidak perlu.
Tidak ada `hanya.admin` karena RBAC menu check sudah menutup; Administrator
aktif oleh CheckMenuAccess. `menu_access.always_allow` `menu-editor` etc
tidak relevan.

## Verifikasi

```text
php vendor/bin/phpunit tests/Feature/LaporanPemasukanPengeluaranTest.php
  OK (6 tests, 40 assertions)

+ PrintLaporanTabelTest + CetakLaporanSenadaTest + LaporanCetakSeragamTest
  + AksesLengkapDanQrTest
  OK (36 tests, 178 assertions); 1 pre-existing PHPUnit doc-comment
  deprecation in CetakLaporanSenadaTest.
```

Uji fungsional mencakup Cash 50k + Transfer 30k + QRIS BRI 20k + Debit 40k;
Deposit/void/nota dibatalkan dikecualikan; rentang hari; cancelled; kas
tak terduga `Keluar` `KAS-MANUAL`; exclusion `Setoran closing (modal
laci)`, `Pengembalian`, `KAS-SETORAN`, `kas_manual Masuk`, baris tanpa
`KAS-MANUAL`, `setoran` simulasi salah referensi; rentang `tgl_dari` /
`tgl_sampai`; render empty + `Cetak`; menu id 68/69 + `menu_access`; print
komponen sudah diuji laporan suites + render `print=1` kompatibel.

## Yang belum diuji
- **Print fisik Epson L120 / printer produksi — BLOCKED.**
- Print browser aktual `window.print()` screenshot round ini **NOT
  TESTED**; print-only components + shared print styles diuji render +
  suites, dan sebelumnya real print PDF Edge di SPK; Laporan print browser
  physical tidak.
- Production `menus` ids 68/69 konflik dengan row lain di server
  produksi **NOT TESTED**; synthetic max id 67. `insertOrIgnore` dipakai;
  jika production 68/69 sudah ada harus cek `url_link` sebelum deploy.
- `QRIS BRI` + `Transfer` vs generic QRIS di produksi sebenarnya hanya
  kasir `QRIS BRI`; `Deposit` dikecualikan; `kas_manual Keluar` sumber
  `KAS-MANUAL-{id}` sesuai source; **no runtime production scan.**
- Permission role selain Administrator di production; migration hanya
  grant Administrator, Setting Akses harus beri `can_view`.
- CI GitHub run di HEAD baru **PENDING** sampai push; lihat CI setelah
  commit + tag backup + push.
- Safari/WebKit; mobile rendering; large printing >366-day filter clamp.
- Kas Kecil, `kas_harian`, `JasaJahit`, `Jersey`, `Pembelian`, `kas
  kurang` tidak dilipat ke scope ini.
- Pemasukan kas manual `kas_manual Masuk`, `konsumen_deposit`, `kas
  kurang`, `kas lebih`, `Deposit`, `Dibayar Pemilik`, pendapatan
  akuntansi `4200`, `4000`, `4100`, `4300`, `kas_harian` `saldo_*`,
  `jumlah_disetor` tidak termasuk permintaan pemasukan per metode ini.
- **Font** physical print + screenshot placeholder non-displayable designs
  (CDR/AI/EPS) + print `skala`/Fit to page + print-media render printed
  sizes bukan sekadar `getComputedStyle` screen.

## Final report format
```
ORION GRAFIKA - LAPORAN FINAL
Status: ...
Task: ...
Branch: ...
HEAD lokal: ...
HEAD remote: ...
Commit perubahan: ...
PR: ...
File berubah: ...
Hasil implementasi: ...
Validasi: PASS [...]; FAIL [...]; NOT TESTED [...]
Screenshot: ...
Risiko atau hambatan: ...
Produksi: TIDAK DISENTUH
Merge/deploy: TIDAK DILAKUKAN
```
```
