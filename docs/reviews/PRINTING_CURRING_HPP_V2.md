# V2 Additive Printing + Curring HPP - Rhinotec DTF60 H2 Scope

Tanggal: 8 Desember 2026
Branch: `feat/fls280-finishing-v2`
Lingkungan: synthetic `percetakan_erp_audit_fix_testing`, no production

## Status

Implementasi **narrow additive printing + curring**, bukan full erpV3 HPP.
**V2 diubah di feature branch, belum production**, tidak apply V2 dari erpV3
verbatim, tidak insert `Rhinotec DTF60 H2` production data, tidak claim `1000W
+ 3200W` nameplate verified.

Condition `GO apply jika safe + no error` hanya untuk software staging; final
status ditentukan full test + smoke + render + print + CI. **Full HPP =
material + non-material + journal reversal?** Slice ini tidak menyentuh jurnal;
hanya `Laporan HPP` `hpp_total` additive. Tidak klaim `laba-rugi` printing +
curring kalau tidak di-jurnal.

## Data source + correction

- User clarification: `curring` satu kesatuan/integrated dengan `Rhinotec DTF`;
  `Rhinotec DTF + satu curring`, example varian **`DTF60 H2`**; printing +
  curring pada satu mesin, printing + curring dihitung per komponen `W` + `jam`,
  no counting dua unit kalau memang termasuk paket.
- Source candidate DTF60 H2 printing `1000 W`, curring `3200 W`, integrated
  unit + matching + physical verification required. Source conflict H4/H5/SS
  tidak dipakai. Production `faktor`, `tarif`, `jam`, kWh, per-unit `Rp`,
  printing + curring actual `W`, nameplate + matching masih harus verify.
- erpV3 research commits `860ee5b`, `2a4ea67`, not production.
- erpV3 HPP patches `dd7dece`, `7ade0d4`, `373bf76`, not verbatim V2.
- Agent `graph-explore` + `general`; skill `graphify`.

## Additive schema

Migration `database/migrations/2026_12_08_240000_add_printing_curring_hpp.php`.

```text
mesin.printing_daya_watt              unsigned int default 0
mesin.curring_daya_watt               unsigned int default 0
mesin.printing_faktor_beban_persen    decimal(5,2) default 100
mesin.curring_faktor_beban_persen     decimal(5,2) default 100

produk.printing_jam_per_unit          decimal(15,4) default 0
produk.curring_jam_per_unit           decimal(15,4) default 0

transaksi_detail.hpp_printing         decimal(15,2) default 0
transaksi_detail.hpp_curring          decimal(15,2) default 0

app_settings.tarif_listrik_per_kwh    decimal(12,2) default 0
```

- No `hpp_snapshot` type change; `hpp_snapshot` contents unchanged.
- No backfill + no recalculation old orders; existing + legacy lines `0`.
- No `hpp_tambahan`, `produk_biaya`, labor/overhead/lain additions in this
  slice. No separate `curring` machine; `printing`, `curring`, `mesin` are
  components, same `mesin.id_mesin`.
- `printing_jam_per_unit`, `curring_jam_per_unit` are **hours per sold unit**;
  `qty` sold units; `jam per unit`, `Rp/jam`, `Rp/unit`, `Rp/order` separate.
- Printing + curring components are both `Mesin`, not `Finishing`, `Jasa`, or
  customer `biaya_cetak`, `biaya_finishing`, `biaya_desain`, `komisi`,
  `potongan`, `subtotal`, `overhead`, `lain`, `tenaga_kerja`, ink/powder.

## Formula

```text
kWh/jam_komponen   = daya_watt_komponen / 1000
                   * faktor_beban_persen_komponen / 100

Rp/jam_komponen    = kWh/jam_komponen * tarif_listrik_per_kwh

Rp/unit_komponen   = Rp/jam_komponen * jam_komponen_per_unit

hpp_printing       = Rp/jam_printing * jam_printing_per_unit * qty
hpp_curring        = Rp/jam_curring  * jam_curring_per_unit  * qty

hpp_total =
    hpp_snapshot      -- existing material + consumed finishing material
  + hpp_printing      -- new printing machine electricity component
  + hpp_curring       -- new curring machine electricity component
```

Margin legacy `margin = subtotal - hpp_snapshot` unchanged. Added
`margin_total` output name in chat; implemented `marginPersenFull` /
`totalMarginFull`, `marginPersen`, `margin`, rendered **Margin Total**.
Implemented `hpp_total`, `hpp_printing`, `hpp_curring`, `hpp_snapshot`,
`hpp_tambahan` not added. `Rp/jam printing + curring` only applies when both
process components run; per unit uses separate printing + curring hours.

## Service + checkout + correction

`app/Services/BiayaMesinHpp.php`:

- `kwhPerJam`, `rpPerJam`, `rpPerUnit`, `hitungItem`
- clamp negative + `faktor 0..100`, `watt`, `hours`, `qty`, `tarif`
- `faktor` is percent `100`, not `1.0`.
- `RpPerJam` rounds 2; order uses source `round(...,2)`.

`PenjualanCheckoutService::tulisItemProduk`:

- Retrieve `produk`, `produk.id_mesin`, `mesin`, `app_settings`.
- Compute `hpp_printing`, `hpp_curring`, `hpp_tambahan` service output; persist
  only `hpp_printing`, `hpp_curring`.
- Update `hpp_printing`, `hpp_curring` **including `0`** for old + new lines.
- Do not alter `hpp_snapshot`, `subtotal`, `harga_jual_snapshot`, `biaya_*`,
  `transaksi`, journal `AccountingService`, inventory, printing + curring
  revenue, customer printed output, `hpp_material`, `hpp_non_material`.
- `$hppMaterialReturned`, `$totalHppMaterialSemua`, `hpp_snapshot`, HPP journal
  remain material only; no printing + curring `Dr/Cr`, no double counting.
- Runs for checkout + `PenjualanController::updateItemNota` changed lines +
  correction through `tulisItemProduk`; unchanged lines preserve snapshots;
  removed lines disappear; `applyApprovedEdit` reversal unaffected.
- Schema guards preserve checkout + master + report pre-migration.

## Master + pengaturan

- `app/Models/Mesin` `$fillable`, `$casts`.
- `MesinController` store + update `printing_daya_watt`, `curring_daya_watt`,
  `printing_faktor`, `curring_faktor` actual implemented names are
  `printing_faktor_beban_persen`, `curring_faktor_beban_persen`; validation +
  schema guards. Blank printing + curring `W=0`; factors `100`.
- `Master Mesin` add + edit printing + curring `W`, `faktor`, `curring` for
  integrated `Rhinotec DTF` + printing + curring. No claim physical nameplate
  `3200W`, model H2 + meter verified.
- `Master Produk` `Jam Printing per Unit`, `Jam Curring per Unit`; store +
  update + edit + reset + validation; `printing`, `curring`; default `0`.
- `AppSetting::$fillable`, `current`, `tarif_listrik_per_kwh`; `Setting
  Aplikasi` `tarif_listrik_per_kwh` masih diterima controller sebagai tarif
  **default** (fallback), tetapi inputnya **dipindah keluar** dari tab Umum -
  lihat bagian tarif per divisi di bawah. Placeholder **Rp 1.444,70** bukan
  auto-seed; actual PLN golongan + tarif verify.
- No claim production master fields are filled. Synthetic H2 test only.

## Tarif listrik per divisi (terpisah dari pengaturan umum)

Migration `database/migrations/2026_12_09_010000_add_tarif_listrik_per_divisi.php`:

```text
mesin.tarif_listrik_per_kwh   decimal(14,2) default 0
```

- Divisi di aplikasi ini = mesin (`DivisiService` membangun tab divisi dari
  tabel `mesin`), jadi tarif disimpan per baris mesin, bukan satu angka global.
- `0` = divisi belum punya tarif dan **ikut tarif default**
  `app_settings.tarif_listrik_per_kwh`; bukan tarif gratis. Fallback ini
  menjaga order/mesin lama tidak mendadak Rp 0.
- `BiayaMesinHpp::tarifEfektif($mesin, $tarifDefault)` dipakai checkout
  (`PenjualanCheckoutService`) sehingga tiap item dihitung dengan tarif divisi
  mesin produknya, bukan satu tarif untuk semua mesin.
- Halaman **terpisah** `/pengaturan-tarif-listrik`
  (`TarifListrikDivisiController`, route `tarif-listrik.index/update`):
  tarif default + tarif per divisi + kWh/jam + Rp/jam printing/curring.
  Input tarif listrik **dihapus** dari tab Umum Pengaturan Aplikasi; tab bar
  Pengaturan Aplikasi menautkan ke halaman ini, dan sidebar punya submenu
  "Tarif Listrik Divisi".
- Akses route memakai menu 37 (`config/menu_access.php`), sama dengan
  Pengaturan Aplikasi. Daya/faktor tetap di Master Mesin, bukan di halaman ini.
- Guard `Schema::hasColumn` menjaga halaman + checkout sebelum migrasi;
  halaman menampilkan peringatan dan tidak menyimpan bila kolom belum ada.
- Tarif hanya memengaruhi order baru; `hpp_printing`/`hpp_curring` yang sudah
  tersimpan tidak dihitung ulang.

## Report + print

`LaporanController::hpp` + `resources/views/laporan/hpp.blade.php`.

Legacy output remains unchanged when `hpp_printing=0`, `hpp_curring=0`.
When nonzero printing + curring appears, separate **Printing + Curring + HPP
Total**, **Detail Printing + Curring** screen + `hidden print:block`, `Cetak`:

```text
HPP Printing
HPP Curring
HPP Printing + Curring
HPP Bahan + Printing + Curring
Margin Total / Margin Total %
Detail Printing + Curring
```

- `totalHpp` legacy `hpp_snapshot`; `totalHppPrinting`, `totalHppCurring`,
  `totalHppPrintingCurring`, `totalHppFull`, `totalMargin`, `totalMarginFull`,
  `marginPersen`, `marginPersenFull`, `hppPrintingCurringAktif`.
- `hpp_printing`, `hpp_curring`, `hpp_total`.
- `hpp_total = hpp_snapshot + hpp_printing + hpp_curring`.
- `totalMarginFull`, `marginPersenFull`.
- **No** `hpp_tambahan`, `hpp_material`, `hpp_non_material`, printing + curring
  keys in `hpp_tambahan_rincian`, no separate `curring` output key.
- Filtering, pagination, `id_mesin`, `RentangTanggal`, `OmzetBersih`, printed
  existing tables unchanged; printed copy retroactive changes not required.
- No customer `kasir`, SPK, `print-nota`, quotation, invoice print output
  modification. No CSS mobile desktop changes.
- **No claim `jobCosting`, `Dashboard`, `Analisis`, `Akuntansi`, `laba-rugi`,
  `neraca`, `EvaluasiMaster`, `Premium`, `Jasa`, `Finishing`, `Quotation`,
  `PenjualanBarang`, `PrintLaporanTabel` full propagation** unless full test
  evidence names it.

## Tests

`tests/Feature/PrintingCurringHppTest.php`, synthetic H2 + tarif divisi.
Targeted bersama `FormatAngkaTest`: **`12 tests, 79 assertions` PASS**
(7 test printing + curring, 5 test format angka).

1. H2 `1000W printing + 3200W curring`, `faktor=100`, `tarif=1444.70`, `qty=3`.
   `printing=.2`, `curring=.3`.
   ```text
   Rp/jam printing = 1444.70
   Rp/jam curring  = 4623.04
   hpp_printing    = 866.82
   hpp_curring     = 4160.74
   hpp_printing + hpp_curring = 5027.56
   ```
   Assertions `printing_kwh_per_jam=1`, `curring_kwh_per_jam=3.2`. H2 `3200W`
   candidate; actual `faktor`, `jam`, `kWh`, `Rp`, nameplate not production.
2. Real `PenjualanCheckoutService::tulisItemProduk` `Rhinotec DTF60 H2`,
   `qty=3`, `printing=.2`, `curring=.3`. `hpp_printing=866.82`,
   `hpp_curring=4160.74`, `hpp_snapshot=0`, `subtotal=100000` unchanged,
   returned material accumulator `0`, `hpp_total=5027.56`. No journal test in
   this additive slice.
3. Actual rendered + printed `laporan/hpp`, `hpp_snapshot=10000`,
   `hpp_printing=1444.70`, `hpp_curring=4623.04`, `subtotal=100000`.
   `totalHppFull=16067.74`, `totalMarginFull=83932.26`. Assert output + print
   + printing + curring + legacy + HPP.
4. Master produk + mesin + `tarif_listrik_per_kwh`; POST `mesin`, `produk`,
   `pengaturan-aplikasi`, printing + curring + `tarif`, `printing`,
   `curring`, `hpp`, matching + `HPP`; synthetic POST + persistence.
5. No printing + curring output when zero + legacy output remains.
6. Tarif per divisi dipakai checkout: mesin tarif khusus `1500/kWh` ->
   `hpp_printing=1500`, mesin tarif `0` -> ikut default `1000/kWh` ->
   `hpp_printing=1000`; `subtotal` tidak berubah.
7. Halaman `/pengaturan-tarif-listrik` render + POST menyimpan tarif per
   mesin (`1500.50`, kosong -> 0) + tarif default `1444.70`; halaman
   pengaturan umum tidak lagi memuat input `tarif_listrik_per_kwh` dan
   menautkan ke halaman tarif.

Full test + render + smoke + print checks see final chat + CI.

Full synthetic test + smoke run: `1683 passed`, `116 skipped`, `0 failed`,
`7863 assertions`, `SMOKE checked=138`, `0` server errors, 3 known 4xx empty
state; temporary smoke test removed after run. Print/render regression `55`, `0 failed`, `256 assertions`,
`9 skipped`, `1 PHPUnit deprecation`. `npm run build` PASS. `git diff --check`
PASS. Final clean test + CI results must match committed HEAD.

## Risks + blocked production verification

- Actual printing + curring `W`, nameplate, model `DTF60 H2`, integrated paket,
  `faktor`, `tarif PLN`, `kWh` printing + curring printing + curring per shift
  + per job, `jam per unit`, printing + curring `Rp/jam`, `Rp/unit`, `Rp/order`,
  actual production hours + curring `curring`, `printing`, `speed`, `width`,
  `temperature`, `pressure`, `startup`, `shutdown`, `matching`, `Rp`, output
  `curring` + printing not physically verified.
- `faktor` is inferred only in test as `100`, not actual `F_printing` +
  `F_curring`. `Rp/kWh` test value `1444.70`, not verified PLN `golongan`.
- **Full `HPP=material+nonmaterial`** incl `tenaga kerja`, `mesin`, `overhead`,
  `lain`, finishing, `printing`, `curring`, `curring` already expenditure,
  printing + curring **operating expense vs inventory HPP** not covered.
- **No journal + reversal + correction accounting** printing + curring; HPP
  journal still material `Cr Persediaan`. No `Dr printing / Cr X`, no `Cr
  curring`. No `Cr printing`, `Cr curring`, `Dr HPP`, `Cr printing`, `Cr
  curring`, no `Dr/Cr`, no `reversal`. `hpp_snapshot`, `hpp_printing`,
  `hpp_curring` are `hpp_total` analysis only.
- `Harga di bawah HPP`, `harga_di_bawah_hpp`, `izinkan`, `tolak`, diskon,
  promo, `biaya_minimum`, `potongan`, `komisi`, `subtotal`, `OmzetBersih`,
  `printing + curring` pricing not implemented.
- Curring **fisik H2** not available; no production test. No production `.env`,
  DB `oriondb`, backups, `C:\xampp\htdocs\grafikaorion`, production migration.
- `git diff --check`, full test, smoke, print + render, CI HEAD match results
  only after final run.

---

# Lanjutan 9 Des 2026 — daya umum, impor referensi, curring khusus DTF

## Daya umum mesin

Migration `2026_12_09_020000_add_daya_umum_mesin.php`:

```text
mesin.daya_watt             unsigned int  default 0
mesin.faktor_beban_persen   decimal(5,2)  default 100
```

- `daya_watt` = daya operasional umum mesin (W).
- `faktor_beban_persen` = porsi pemakaian rata-rata saat bekerja (%).
- **Fallback, bukan tambahan.** `BiayaMesinHpp::dayaPrintingEfektif()` memakai
  `printing_daya_watt` bila > 0; hanya bila 0 dipakai `daya_watt`. Jadi mesin
  yang sudah punya angka printing tidak berubah HPP-nya.
- `BiayaMesinHpp::faktorPrintingEfektif()` mengikuti aturan yang sama: faktor
  printing bila printing watt diisi, kalau tidak faktor umum.
- Tujuannya menampung mesin non-cetak (mis. press roll Pengda 21 kW) tanpa
  memaksa angka press masuk ke kolom "printing".

## Curring hanya Rhinotec / Rhino DTF

- `BiayaMesinHpp::adalahDtf($mesin)` memeriksa nama + tipe mesin untuk
  `DTF`/`RHINOTEC`/`RHINO`.
- `dayaCurringEfektif()` dan `faktorCurringEfektif()` mengembalikan 0 untuk
  mesin non-DTF, sehingga `curring_daya_watt` yang terlanjur terisi pada mesin
  lain **tidak** menambah HPP.
- Halaman `/pengaturan-tarif-listrik` hanya menampilkan baris curring untuk
  DTF; mesin lain menampilkan "tanpa curring (bukan DTF)".
- Field curring tetap ada di Master Mesin agar data lama tidak hilang.

## Referensi daya mesin (cocok-saja, tidak menambah aset)

`app/Services/ReferensiDayaMesin.php` + migration
`2026_12_09_030000_impor_mesin_daya_referensi.php`.

Referensi **hanya mengisi daya mesin yang sudah ada di daftar**. Awalnya
service ini menambah baris mesin yang belum ada; itu keliru karena daftar
mesin pemilik sudah final dan nama pabrikan berbeda dari nama internal,
sehingga muncul duplikat (CSPMINI1200 di samping Century Star, Flora 512i di
samping Flora Outdoor). Sekarang tidak ada `insert` sama sekali.

| Nama internal pemilik | Nama pabrikan | daya_watt | printing W | curring W | Sumber |
|---|---|---|---:|---:|---:|---|
| RHINO DTF | Rhinotec DTF60 | 1000 | 1000 | 3200 (H2) | riset publik |
| CENTURY STAR | CSPMINI1200 | 2000 | 2000 | 0 | working power vendor |
| EPSON F7270 | — | 460 | 460 | 0 | brosur Epson |
| EPSON S80670 | — | 745 | 745 | 0 | brosur Epson |
| FLORA OUTDOOR | Flora 512i | 3000 | 3000 | 0 | vendor KM512i |
| ROLAND G540 | GX-540 | 140 | 0 | 0 | estimasi cutter 54" |
| LAMINASI ROLL A3 | — | 800 | 0 | 0 | estimasi laminator meja |
| PENGDA | PD-1737C | 21000 | 0 | 0 | name Bhinneka PD-1737C |

Sifat:

- **cocok-saja**: tidak pernah menambah mesin/aset baru;
- idempoten (dijalankan ulang hasilnya sama);
- **tidak menimpa** daya non-zero milik operator;
- hanya mengisi kolom yang masih 0/kosong;
- curring hanya diisi untuk DTF dan hanya bila varian H2/H4/H5 terbaca;
- pencocokan nama toleran token (`ESPON F7270`, `CENTURY STAR`/`CSPMINI1200`,
  `FLORA OUTDOOR`/`512I`, `PENGDA`/`PD1737`);
- bila satu referensi cocok dengan beberapa baris mesin, hasil mengembalikan
  catatan agar duplikat diperiksa manual (tidak ada penghapusan otomatis);
- migrasi **dilewati saat unit test** (`app()->runningUnitTests()`) supaya data
  referensi tidak mengotori fixture `RefreshDatabase`. Perilakunya diuji
  langsung lewat `ReferensiDayaMesinTest`.

**Semua angka adalah riset web publik, bukan nameplate fisik dan bukan meter
kWh.** Operator wajib memverifikasi.

## Produk yang jam printing-nya masih 0

`TarifListrikDivisiController::produkBelumJam()` menampilkan maksimal 20 produk
aktif yang `printing_jam_per_unit <= 0`. Tanpa jam per unit, berapa pun watt dan
tarif yang diisi, `hpp_printing` tetap Rp 0. Ini menjelaskan keluhan "kWh mesin
belum berpengaruh ke HPP".

## Log Aplikasi (bukan Log Aktivitas)

Halaman `/log-aplikasi` (`LogAplikasiController`) membaca ekor
`storage/logs/laravel.log` / `laravel-YYYY-MM-DD.log`:

- baca-saja, hanya 2 MB terakhir, maksimal 1000 baris;
- filter tingkat + pencarian teks + ringkasan per tingkat;
- whitelist nama berkas (menolak `../.env`);
- akses menu 60 (Audit/Owner), Administrator selalu lolos, role lain 403.

Ini terpisah dari Log Aktivitas (audit trail database) yang sudah ada.

## Validasi sesi ini

- `PrintingCurringHppTest` + `ReferensiDayaMesinTest` + `LogAplikasiTest`:
  14 tes, 95 asersi, PASS.
- Regresi `FormatAngkaTest`, `DivisiOtomatisTest`, `DivisiTabBadgeTest`,
  `KasClosingPerDivisiTest`, `MonitoringCetakTest`: 31 tes, 129 asersi, PASS.
- Smoke seluruh route GET: `checked=139`, 0 HTTP 500, 3 known 404.
- Full suite DB sintetis: `1690 passed`, `116 skipped`, `0 failed`,
  `7905 assertions` (405 dtk).
- `php -l` + `git diff --check` PASS.
- Full suite dan CI dicatat di laporan chat akhir dan harus cocok dengan HEAD
  yang di-commit.

## Lanjutan 9 Des 2026 — audit V3, tarif riset, tabel daya, Log Aplikasi

### Cara erpV3 menampilkan biaya kWh (audit)

- `app/Services/BiayaListrikMesin.php`: `kWh/jam = watt/1000 x faktor/100`,
  `Rp/jam = kWh/jam x tarif`; konstanta `TARIF_BAWAAN = 1444,70`.
- Master Mesin: kolom **Daya Listrik** berisi watt, faktor beban, kWh/jam, dan
  Rp/jam. Master Produk: panel "Rujukan Listrik Mesin".
- Sumber angka: `docs/reviews/LISTRIK_MESIN_HPP_20261208.md` dan
  `DAYA_MESIN_CETAK_SURVEY_20261208.md` (riset publik, bukan meter kWh).

### Yang disamakan/diperbaiki di V2

- `BiayaMesinHpp::TARIF_BAWAAN`, `TARIF_RISET`, `tarifDefaultEfektif()`.
  Tarif default 0 **tidak lagi** membuat HPP listrik Rp 0; dipakai tarif riset
  B-2/TR Rp 1.444,70/kWh sampai operator mengisi golongan nyata.
- `/pengaturan-tarif-listrik`: panel referensi tarif PLN (B-1/TR 1.300 VA
  Rp 966, B-1/TR 2.200–5.500 VA Rp 1.100, B-2/TR Rp 1.444,70, B-3/TM &
  I-3/TM LWBP Rp 1.035,78) dengan tombol isi cepat. Angka dari Permen ESDM
  7/2024; bukan pembacaan rekening PLN.
- Master Mesin (`/mesin`): kolom **Daya Listrik** menampilkan W, faktor beban,
  kWh/jam, dan Rp/jam; baris curring hanya untuk DTF.
- Master Mesin — modal tambah: isian curring disembunyikan dan di-`disable`
  sampai nama/tipe terbaca DTF. Modal edit non-DTF tidak merender curring.
  `store()`/`update()` memaksa `curring_* = 0` untuk mesin non-DTF agar data
  lama tidak ikut terhitung.

### Log Aplikasi (ditulis ulang)

- Entri dikelompokkan per header `[waktu] env.LEVEL`; stack trace menjadi satu
  entri, bukan baris lepas.
- **Error tersembunyi**: baris tanpa penanda level yang mengandung `PHP Fatal
  error`, `SQLSTATE`, `Uncaught`, `Allowed memory size`, timeout, dsb.
  ditampilkan sebagai entri "Error tersembunyi" dengan penanda jenisnya.
- Baris bermasalah yang muncul setelah entri lain dipisah menjadi entri
  sendiri, kecuali jelas lanjutan (`#0 ...`, indentasi, JSON konteks).
- Ringkasan menghitung level + jumlah tersembunyi; ada filter "Hanya masalah"
  dan tombol buka/tutup jejak lengkap.
- **Bug ditemukan & diperbaiki saat uji**: baris kosong penutup berkas
  membuang entri terakhir (entri INFO terakhir hilang). Sekarang baris kosong
  menutup entri dengan menyimpannya lebih dulu.
- Tes regresi baru: `test_error_tersembunyi_tanpa_penanda_level_tetap_ditampilkan`.

### Validasi lanjutan

- `LogAplikasiTest` + `PrintingCurringHppTest` + `ReferensiDayaMesinTest`:
  17 tes, 119 asersi, PASS.
- Full suite DB sintetis: `1694 passed`, `116 skipped`, `0 failed`,
  `7933 assertions` (369 dtk), dijalankan pada kode yang di-commit.
- Smoke seluruh route GET: `checked=139`, 0 HTTP 500, 3 known 404.
- `php -l` + `git diff --check` PASS.

## Lanjutan 9 Des 2026 (2) — tiga mesin tanpa daya & simpan kembali 0

### Penyebab nilai daya kembali 0

`MesinController::store()/update()` diam-diam membuang `daya_watt` bila kolom
`mesin.daya_watt` belum ada (migrasi `2026_12_09_020000` belum dijalankan).
Form tetap tampil, jadi terlihat seperti "input lalu kembali 0". Sekarang:

- halaman Master Mesin menampilkan banner merah dengan perintah
  `php artisan migrate --force` + `config:clear` bila kolom belum ada;
- penyimpanan tetap menyimpan nama/tipe, tetapi mengembalikan pesan error
  yang menjelaskan daya tidak tersimpan (tidak lagi senyap);
- setelah migrasi, isian daya tersimpan normal (diuji di
  `test_mesin_non_dtf_selalu_disimpan_tanpa_curring`).

### Data tiga mesin yang dilengkapi

| Mesin | Daya | Dasar | Catatan |
|---|---:|---|---|
| PENGDA | 21.000 W | Bhinneka PD-1737C | token `PENGDA` agar nama singkat tetap cocok |
| ROLAND G540 | 140 W | riset cutter 54 inci | plotter/cutter, hanya daya umum |
| LAMINASI ROLL A3 | 800 W | riset laminator meja 600–1.000 W | hanya daya umum |

Angka Roland dan laminasi adalah **estimasi riset**, bukan nameplate terbaca;
wajib diverifikasi. Keduanya hanya mengisi kolom daya umum (bukan printing),
dan tidak dianggap curring.

### Koreksi: referensi tidak boleh menambah aset mesin

Percobaan pertama membuat mesin baru bila tidak ada nama yang cocok. Itu salah:
daftar mesin pemilik sudah final dan nama pabrikan berbeda dari nama internal,
sehingga hasilnya duplikat.

| Nama pabrikan (referensi lama) | Mesin pemilik yang sebenarnya |
|---|---|
| `CSPMINI1200 DIRECT PRINT KAIN` | **CENTURY STAR** |
| `FLORA 512I` | **FLORA OUTDOOR** |
| `RHINOTEC DTF60 H2` | **RHINO DTF** |

Perbaikan: `ReferensiDayaMesin::pasang()` sekarang **cocok-saja** — tidak ada
`insert`. Token ditambah (`CENTURY STAR`, `CSPMINI1200`, `FLORA OUTDOOR`,
`512I`, `RHINO`) supaya referensi menempel ke baris yang sudah ada. Bila satu
referensi cocok ke lebih dari satu baris, service hanya mengisi baris pertama
dan mengembalikan catatan agar duplikat diperiksa manual (tidak ada
penghapusan otomatis yang bisa memutus `produk.id_mesin`).

### Tombol "Lengkapi dari Referensi"

Route `POST /mesin/lengkapi-daya` → `MesinController::lengkapiDaya()` memanggil
`ReferensiDayaMesin::pasang()` (cocok-saja, idempoten, hanya mengisi yang masih
0) dan menampilkan ringkasan dilengkapi/dilewati/tidak cocok. Tidak ada mesin
baru yang ditambahkan.


## Lanjutan 9 Des 2026 (3) — tagihan listrik per titik + air/gaji ke HPP

### Tidak ada hardcode

Setiap nilai — tagihan listrik, kWh rekening, periode, nama titik, pemetaan
mesin→titik, tarif per kWh, biaya overhead (nama, kategori, nominal, aktif),
daya mesin, jam per unit — **hanya dari database + halaman pengaturan**.
Tidak ada angka tagihan/kWh/watt/tarif, nama mesin, nama biaya, atau data
bawaan di kode. Tidak ada seed angka di migrasi. Halaman pemilik mengisi:

- `/pengaturan-tarif-listrik` → tambah/ubah/hapus titik listrik, simpan kWh,
  periode, tagihan; pilih titik per mesin; **Terapkan** menulis tarif titik
  ke `mesin.tarif_listrik_per_kwh`; tambah/ubah/hapus biaya overhead bulanan;
  tarif default + tarif per mesin.
- Master Mesin → daya mesin (nameplate/meter), faktor beban.
- Master Produk → jam printing/curring per unit.

### Koreksi: rencana sementara dibatalkan

Bagian-bagian lebih awal di dokumen ini yang menyebut `ReferensiDayaMesin`,
`pasangTitikBawaan`, `TITIK_BAWAAN`, `TARIF_BAWAAN`, `TARIF_RISET`, fallback
tarif riset B-2/TR, atau tombol "Lengkapi dari Referensi" menunjukkan rencana
awal yang **dibatalkan** atas perintah pemilik ("jangan pernah membuat
hardcode apapun"). Berikut kondisi kode saat ini:

- `app/Services/ReferensiDayaMesin.php`, `routes` `mesin.lengkapi-daya`,
  `MesinController::lengkapiDaya`, migrasi `2026_12_09_030000`, dan test
  terkait **dihapus**.
- `ListrikHpp::TITIK_BAWAAN`, `ListrikHpp::pasangTitikBawaan()` **dihapus**.
- `BiayaMesinHpp::TARIF_BAWAAN`, `BiayaMesinHpp::TARIF_RISET`,
  `BiayaMesinHpp::SUMBER_TARIF`, fallback `1.444,70` **dihapus**.
  `tarifDefaultEfektif()` hanya mengembalikan nilai pengaturan (0 = belum
  diisi, bukan tebakan).
- `BiayaMesinHpp::adalahDtf()` hanya melihat tipe/nama mesin berisi `DTF`
  di database, tanpa daftar merk/nama mesin di kode. Pencocokan nama mesin
  ke titik listrik **dihapus**; pemetaan `mesin.titik_listrik_id` manual.
- Migrasi `2026_12_09_040000_listrik_titik_dan_biaya_overhead` hanya membuat
  skema + kolom; tabel `listrik_titik`, `biaya_overhead_bulanan`,
  `transaksi_detail.hpp_overhead` kosong sampai diisi pemilik.

### Model penetapan (tetap)

- `listrik_titik`: tagihan rupiah per meteran, kWh rekening (opsional),
  periode, catatan. `mesin.titik_listrik_id` menghubungkan mesin ke titik.
- **Tarif titik = tagihan / kWh titik.** Sumber kWh: (1) angka rekening bila
  diisi; (2) estimasi `Σ (kWh/jam mesin × jam mesin bulan itu)` dari
  `transaksi_detail.qty × (produk.printing_jam_per_unit + curring_jam_per_unit)`.
  Tanpa kWh dan tanpa transaksi, tarif = null dan Terapkan ditolak —
  aplikasi tidak menebak.
- `biaya_overhead_bulanan`: air, gaji, dan biaya tetap lain. Dialokasikan
  **per jam mesin**: `tarif = total biaya aktif / jam mesin bulan lalu`.
  Checkout memakai tarif bulan sebelumnya (predetermined rate); bila bulan
  lalu kosong, dicari mundur maksimal 6 bulan; bila tetap 0, overhead 0.
- `transaksi_detail.hpp_overhead` per baris nota:
  `(jam printing + jam curring DTF) × qty × tarif/jam`. Laporan HPP kolom
  Overhead + HPP Total + margin.
- Tidak ada data pemilik (mis. tagihan November 2026) yang ditanam di kode;
  angka yang pernah disampaikan pemilik harus diisi lewat aplikasi ke DB.

### Batasan

- Estimasi kWh hanya pembagi tagihan, bukan pengganti meter. Bila
  `printing_jam_per_unit` produk masih 0, kWh terestimasi terlalu kecil.
- Overhead per jam memakai jam mesin tercatat, bukan jam operasional nyata.
- Order lama tidak dihitung ulang; hanya nota baru memakai tarif baru.
- Listrik + overhead tidak masuk jurnal; komponen HPP laporan.
- Rekening PLN penuh (kWh, PPJ, abonemen) tidak diimpor otomatis; kWh per
  titik diisi manual bila ingin tarif pasti.

## Lanjutan 9 Des 2026 (4) — HPP total di semua laporan

### Celah yang ditemukan

HPP additive (bahan + printing + curring + overhead) baru dipakai di Laporan
HPP. Halaman lain masih menjumlahkan `hpp_snapshot` saja sehingga laba/margin
mereka terlalu tinggi:

- Dashboard Eksekutif `ringkasan()` → `hpp` hanya bahan;
- Profitabilitas per produk/pelanggan/mesin → `hpp` hanya bahan;
- Analisis (`/analisis`) → margin = subtotal − bahan;
- Job Costing (`/laporan/job-costing`) → HPP per nota hanya bahan;
- Breakdown divisi di Laporan HPP → margin divisi hanya bahan.

### Perbaikan

`app/Support/HppTotal.php` = satu ekspresi SQL HPP total:
`COALESCE(hpp_snapshot,0) + hpp_printing + hpp_curring + hpp_overhead`
(tiap kolom additive dicek `Schema::hasColumn`; pre-migration = 0). Dipakai di
kelima tempat di atas. Tidak ada angka/nama mesin/tarif di helper ini.

### Bukti (sintetis, bukan data produksi)

`HppSemuaSektorTest` (4 tes) menyiapkan satu nota: bahan 150.000 + printing
10.000 + curring 5.000 + overhead 20.000 = HPP 185.000, omzet 500.000, lalu
memeriksa:

- Dashboard: `hpp=185.000`, `biaya_aktual=185.000`, `laba_kotor=315.000`, `margin=63,0%`;
- Profitabilitas produk/pelanggan/mesin: `hpp=185.000`, `laba=315.000`, `margin=63,0%` (bila hanya bahan hasilnya 70,0% — jadi tes membedakan);
- Analisis: `marginPersen=63,0`;
- Job Costing: `hpp=aktual=185.000`, `laba=315.000`;
- Laporan HPP: komponen 150.000 / 10.000 / 5.000 / 20.000, total 185.000, margin 315.000, dan breakdown divisi `total_hpp=185.000`.

Full suite DB sintetis: **1699 passed, 116 skipped, 0 failed, 7994 assertions**.

### Status mesin CSPMINI1200 / FLORA 512I

- Tidak ada kode yang membuat, menggabungkan, atau mencocokkan kedua nama itu
  otomatis; keduanya baris mesin biasa. Identitasnya (CSPMINI1200 = CENTURY
  STAR, FLORA 512I = FLORA OUTDOOR) hanya diketahui pemilik, bukan hardcode.
- Daya/tarif yang tersimpan di baris itu TIDAK dapat diperiksa dari sesi ini
  (DB produksi `oriondb` dilarang diakses), dan TIDAK ada tarif yang diisi ke
  data pemilik dari sesi ini. Pengisian dilakukan pemilik lewat
  `/pengaturan-tarif-listrik` + Master Mesin.
- Watt riset yang pernah tercatat di dokumen (CENTURY STAR 2000 W printing,
  FLORA OUTDOOR 3000 W printing, dll.) adalah estimasi riset, bukan nameplate
  terverifikasi; untuk LAINNYA (printer L121/L1800) belum ada riset watt.

### Diverifikasi (sintetis, bukan data produksi/lapangan)

- **Full suite synthetic** `php artisan test`, DB `percetakan_erp_audit_fix_testing`
  (127.0.0.1:3307, bukan `oriondb`, tanpa produksi): **1695 passed, 116 skipped,
  0 failed, 7958 assertions**. `git diff --check` PASS. `php -l` PASS.
- **Uji presisi `HppAkurasiPresisiTest`** (2 tes, 44 asersi): rekonsiliasi
  tepat sen per komponen + total Laporan HPP; contoh kerja sintetis:
  - Titik A tagihan 2.174.000 / kWh 1.500 → tarif **Rp 1.449,33**/kWh.
  - Titik B tagihan 1.698.645 / kWh 1.175 → tarif **Rp 1.445,66**/kWh.
  - Titik C tagihan   500.000 / kWh   321 → tarif **Rp 1.557,63**/kWh.
  - Overhead aktif contoh Rp 335.000 + 11.500.000 + 150.000 = **Rp 11.985.000**;
    jam mesin tercatat 50 jam → **Rp 239.700**/jam. (Skenario pemeriksaan,
    bukan tagihan nyata; tidak ada angka ini di kode.)
  - Rekonsiliasi proof sementara (dibersihkan): `HPP total vs komponen diff=0`;
    `Margin vs omzet-HPP diff=0`; contoh qty=4 + printing + curring + overhead +
    bahan = HPP total baris **Rp 505.487,19**; margin total **Rp 494.512,81
    (49,45%)**; filter tanggal hanya memuat baris periodenya.
- `ListrikOverheadHppTest` 4 tes/32 asersi (titik kWh, estimasi, meta manual,
  overhead checkout; data sintetis).
- **Bukti vs data lapangan:** perhitungan terbukti akurat secara sistematis
  (satuan, pembulatan sen, alokasi, rekonsiliasi, render, form, order baru).
  **BELUM** diverifikasi terhadap rekening PLN/kWh per meter nyata, nameplate
  watt nameplate, jam per unit terukur, atau data transaksi produksi: produksi
  & DB `oriondb` tidak disentuh. Keakuratan 100% terhadap data lapangan
  memerlukan pemilik mengisi tagihan + kWh per titik, watt + faktor + jam per
  unit per mesin/produk, lalu membandingkan Laporan HPP bulan periode dengan
  rekening nyata di staging; hasilnya belum dapat diklaim di sini.

---

## Audit lanjutan 10 Des 2026 - tampilan, pembukuan, dan HPP nota

Audit ulang diminta pemilik: "mulai dari tampilan yang tidak teratur sampai ke
pembukuannya, juga penghitungan ke HPP sampai sempurna". Uji dibuat LEBIH DULU
(`tests/Feature/AuditTarifListrikTest.php`, 6 tes, data sintetis), semuanya GAGAL
sebelum perbaikan, lalu PASS sesudahnya.

### Cacat yang terbukti (sebelum perbaikan)

1. **Form bersarang di halaman tarif.** Tombol hapus overhead berada di dalam
   `<form>` simpan overhead. HTML tidak mengizinkan form di dalam form, jadi
   tombol hapus tidak pernah mengirim ke rute hapus (browser menutup form luar
   lebih dulu). Uji memeriksa struktur HTML, bukan tampilan.
2. **Label jumlah titik ditulis mati** "Listrik (3 titik)" walau data berisi 2
   atau 4 titik; kartu ringkasan juga menulis "Air + Gaji" padahal kategorinya
   bebas (air, gaji, lain-lain).
3. **Edit nota tidak menghitung ulang HPP listrik.** `perbaruiBarisItemProduk()`
   hanya menghitung ulang `hpp_overhead`; `hpp_printing`/`hpp_curring` tetap
   memakai qty lama saat operator mengubah qty/produk pada koreksi nota.
4. **Item "tetap" ikut ter-reprice.** Jalur `perbaruiItemProdukTanpaStok()`
   (item yang isinya tidak berubah) memakai fungsi yang sama sehingga overhead
   dihitung ulang dengan tarif hari ini - melanggar aturan "order lama tidak
   dihitung ulang".
5. **Nota dari penawaran tidak punya HPP listrik/overhead.**
   `QuotationController::buatNota()` hanya menulis `hpp_snapshot`; produk yang
   sama bisa punya HPP berbeda tergantung dibuat dari kasir atau dari penawaran.
6. **Tidak ada jalur impor data pemilik.** Mengisi 3 titik + 9 mesin + 2
   overhead harus manual satu per satu; tidak ada cara aman memasukkan angka
   survey tanpa menyentuh kode.

### Perbaikan

- `PenjualanCheckoutService::simpanHppMesinBaris()` menjadi SATU jalur hitung +
  simpan `hpp_printing`, `hpp_curring`, `hpp_overhead` per baris nota. Dipakai
  order baru (`tulisItemProduk`), koreksi nota (`perbaruiBarisItemProduk`), dan
  nota dari penawaran (`QuotationController::buatNota`). Tidak ada angka, nama
  mesin, atau tarif di dalamnya.
- `perbaruiBarisItemProduk(..., bool $hitungUlangHpp = true)`: item yang isinya
  tidak berubah dipanggil dengan `false`, jadi HPP tersimpan dipertahankan.
- View tarif: tombol hapus overhead memakai `formaction` pada form simpan
  (tanpa form bersarang), jumlah titik/overhead dihitung dari data, header
  kolom overhead ditambahkan, label generik "Overhead Tetap".
- Audit trail: `simpanTitik()` mencatat nilai lama→baru (nama, tagihan, kWh,
  periode); `simpanOverhead()` mencatat perubahan nama dan status aktif, bukan
  hanya nominal. Perubahan tarif titik tetap tercatat lewat
  `ListrikHpp::terapkanKeMesin()`.
- Impor JSON `POST /pengaturan-tarif-listrik/impor` (menu 37): titik, pemetaan
  nama mesin→titik, dan overhead. **Tidak membuat/menghapus mesin**; nama mesin
  atau titik yang tidak dikenal dilaporkan di session `peringatan`. `terapkan_tarif`
  opsional untuk menulis tarif titik ke mesin.

### Pembukuan: mengapa listrik/overhead TIDAK dijurnal ulang

- `AccountingService::postPenjualan()` sengaja hanya menjurnal HPP **bahan**
  (Dr HPP 5000 / Cr Persediaan Bahan Baku). Listrik dan overhead tetap sudah
  dicatat sebagai **beban tersendiri** saat dibayar (kas/beban usaha), jadi
  menjurnalnya lagi sebagai HPP nota akan menggandakan beban di Laba Rugi.
- Karena itu HPP total (bahan + listrik + overhead) hanya dipakai untuk
  **laporan manajerial**: Laporan HPP & Margin, Dashboard Eksekutif, Analisis,
  Job Costing, breakdown divisi. Ekspresinya satu: `App\Support\HppTotal`.
- Konsekuensi yang harus dipahami operator: margin di laporan manajerial =
  omzet - HPP penuh; laba di buku besar = omzet - HPP bahan - beban listrik/air/
  gaji yang benar-benar dibayar. Selisihnya bukan bug, tetapi dua sudut pandang
  yang berbeda dan tidak boleh dijumlahkan.

### Data pemilik (tagihan nyata) - belum ditulis dari sesi ini

Berkas `docs/reviews/assets/tarif-listrik-2026-11.json` berisi angka yang
diberikan pemilik: 3 titik (2.174.000 / 1.698.645 / 500.000), kWh 1.500 / 1.175
/ 321, Air PAM 335.000, dan Gaji Staf 11.500.000. Berkas ini **contoh untuk
diimpor operator**, bukan seed: aplikasi tidak memuatnya otomatis, dan nama
mesin di dalamnya harus dicocokkan dengan Master Mesin (nama yang tidak cocok
dilewati + dilaporkan, tidak dibuatkan mesin baru).

### Bukti uji

- `AuditTarifListrikTest` 6 tes/34 asersi PASS (sebelum perbaikan: 5 FAIL):
  struktur form + label dinamis; edit nota menghitung ulang printing/curring;
  item tetap tidak ter-reprice; nota dari penawaran mengisi HPP listrik; impor
  tidak membuat mesin dan melaporkan nama tak dikenal; **berkas
  `assets/tarif-listrik-2026-11.json` diimpor ke DB sintetis menghasilkan 3
  titik (Rp 1.449,33 / 1.445,66 / 1.557,63 per kWh), overhead aktif
  Rp 11.835.000, dan 9 mesin terpetakan tanpa satu mesin baru**.
- Regresi: `ListrikOverheadHppTest`, `HppSemuaSektorTest`, `QuotationTest`,
  `KasSesiTest` (24 tes), `FinishingBahanTerpakaiTest`,
  `KoreksiNotaDiskonTest`, `StatusTransitionTest`, `PenjualanSekaliJalanTest`,
  `PenjualanSusulanModeTest`, `NotaKoreksiCetakTest` (40 tes) semuanya PASS.
- Tetap NOT TESTED terhadap data lapangan: nilai kWh rekening nyata, nameplate
  watt, jam per unit terukur, dan nama mesin di `oriondb` (dilarang diakses).

Full suite sintetis setelah perbaikan (`DB_PORT=3307`,
`percetakan_erp_audit_fix_testing`, bukan `oriondb`): **1705 passed, 116
skipped, 0 failed, 8028 assertions** (396 dtk). `php -l` dan `git diff --check`
PASS. Tidak ada merge/deploy dan tidak ada akses produksi.

---

## 10 Des 2026 - duplikat mesin di tarif listrik + perapian tampilan

### Kenapa ada dua nama mesin di halaman tarif

Halaman `/pengaturan-tarif-listrik` **tidak membuat mesin**. Daftar pemetaan dan
daftar tarif per divisi membaca apa adanya baris `mesin` dari Master Mesin
(`Mesin::orderBy('nama_mesin')`). Bila satu mesin fisik tercatat dua kali - satu
baris memakai nama merek, satu baris memakai nama model - keduanya muncul
sebagai dua baris terpisah dengan daya dan tarif masing-masing.

Penyebabnya data master, bukan logika halaman: penambahan mesin dari dua
kesempatan berbeda (input manual awal vs. pencocokan nama model saat riset
daya) menghasilkan dua baris untuk aset yang sama. `ReferensiDayaMesin` hanya
melengkapi baris yang sudah ada dan tidak pernah membuat/menghapus mesin, jadi
baris ganda tetap ganda.

### Perbaikan: gabungkan mesin duplikat (operator, bukan hardcode)

Kartu baru **Gabungkan Mesin Duplikat** = `POST /pengaturan-tarif-listrik/mesin/gabung`
(`TarifListrikDivisiController::gabungMesin`). Operator memilih:

- **mesin utama** (dipertahankan: nama, titik, tarif),
- **baris duplikat** (dihapus setelah referensinya dipindah),
- opsional: ambil **daya & faktor beban** dari baris duplikat (dipakai bila
  angka watt yang benar ada di baris model).

Yang dilakukan, semuanya dalam satu transaksi:

| Tabel | Tindakan |
|---|---|
| `produk`, `jasa`, `bahan_baku`, `finishing` | `id_mesin` dipindah ke mesin utama |
| `karyawan_mesin` | dipindah; baris yang sudah ada di mesin utama dibuang supaya tidak duplikat |
| `pemakaian_tinta` | dipindah; bila bahan+dasar sudah ada di mesin utama, angka mesin utama dipertahankan dan baris duplikat dibuang |
| `monitoring_mesins` | dipindah bila mesin utama belum punya; bila sudah punya, baris duplikat dilepas (`id_mesin` NULL) dan dilaporkan |
| `mesin` | setelan kosong di mesin utama diisi dari duplikat; baris duplikat dihapus |

Tidak ada nama mesin, merek, atau model di kode. Nama pada contoh di dokumen
ini hanya penjelasan; aplikasi tidak mencocokkan teks apa pun. Setiap
penggabungan dicatat `AuditLogger` (`merged`) berisi nama duplikat, mesin utama,
dan jumlah referensi yang dipindah.

### Perapian tampilan dan label isian

Halaman ditulis ulang memakai baris `flex-wrap` (bukan grid 12 kolom padat)
supaya nama mesin tidak terpotong satu huruf per baris pada layar sempit:

- ringkasan biaya: 1 kolom di ponsel, 3 kolom di layar lebar;
- tiap titik listrik menjadi kartu sendiri: nama + tarif efektif di atas,
  isian di tengah, tombol "Simpan perubahan" / "Terapkan tarif" di kanan bawah;
- label isian diperjelas beserta satuan dan hint:
  - **Nama titik / meteran** - "Nama bebas, mis. Titik 1 - ruang produksi";
  - **Tagihan / bulan (Rp)** - "Angka dari rekening/token";
  - **Pemakaian (kWh)** - "Dari rekening. 0 = estimasi";
  - **Periode** - format `YYYY-MM`;
  - **Catatan (opsional)** - "Hanya keterangan, tidak memengaruhi hitungan";
  - **Tarif default (Rp per kWh)** dan **Tarif mesin (Rp/kWh)**;
  - overhead: **Nama biaya**, **Nominal / bulan (Rp)**, **Status HPP**;
  - gabung mesin: **Mesin yang dipertahankan** dan **Mesin duplikat**;
- pemetaan mesin menampilkan tipe + daya (dan curring untuk DTF) di kiri,
  dropdown titik dengan lebar tetap di kanan;
- tombol hapus overhead tetap memakai `formaction` (tanpa form bersarang);
- ringkasan jumlah titik/biaya tetap dihitung dari data.

### Bukti uji (sintetis)

- `GabungMesinDuplikatTest` (4 tes): referensi produk/bahan/tinta/karyawan/
  monitoring pindah, baris duplikat hilang, konflik `unique` tidak menghasilkan
  baris ganda dan tidak menimpa angka mesin utama, opsi ambil daya dari baris
  model bekerja, gabung ke diri sendiri ditolak, halaman menampilkan label baru.
- `AuditTarifListrikTest` (6 tes) tetap PASS, termasuk larangan form bersarang
  dan jumlah titik dinamis.
- Total dua berkas: **10 tes / 65 asersi PASS** sebelum full suite dijalankan.

### Full suite 10 Des 2026 (setelah gabung mesin)

`DB_PORT=3307`, database `percetakan_erp_audit_fix_testing` (bukan
`oriondb`): **1709 passed, 116 skipped, 0 failed, 8059 assertions**
(380 dtk). `php -l` controller/route/tes PASS; `git diff --check` PASS.
Duplikat yang **sudah telanjur ada** di database pemilik tidak dihapus
otomatis oleh kode - operator memilih pasangan mesin di kartu
"Gabungkan Mesin Duplikat" pada `/pengaturan-tarif-listrik`, karena hanya
operator yang tahu dua baris itu benar-benar satu aset fisik. Kode tidak
pernah mencocokkan nama merek/model.

---

## 10 Des 2026 - redesign kontainer Pemetaan Mesin ke Titik Listrik

Melanjutkan: dua mesin duplikat sudah dihapus pemilik karena dibuat pihak
lain. Kartu **Pemetaan Mesin ke Titik Listrik** ditulis ulang (satu kontainer
yang sama; `form action`, `name="mesin_titik[id_mesin]"`, `value`, `id`,
`@selected`, dan tidak ada perubahan kontroler/route/pendaftaran mesin).

**Yang kelihatan sekarang:**

- Toolbar: kolom **Cari** (nama mesin/tipe, hiding baris tanpa cocok),
  filter chip **Semua / Belum dipetakan / Sudah dipetakan** + jumlahnya,
  kalimat jumlah "X dari Y mesin ditampilkan · Z belum dipetakan".
- Baris per mesin (kartu, padding stabil, border, hover):
  - nama mesin tebal + **status pill Terhubung / Belum dipetakan**,
  - badge `DTF`, `Divisi`/`Pendukung`, `Daya belum diisi` bila relevan,
  - baris ringkas `Tipe:` / `Printing:` W / `Curring:` W (curring hanya DTF),
  - kolom **Titik listrik (meteran)** dengan label terlihat + dropdown lebar
    konsisten + petunjuk `→ Nama titik` vs `Tidak dihitung listrik`.
- Kalimat keterangan: kosong = tidak dihitung listrik; satu mesin satu titik,
  satu titik bisa dipakai banyak mesin.
- Empty state khusus "Tidak ada mesin yang cocok."
- Footer: penjelasan simpan + tombol **Simpan Pemetaan** (min 44px).
- Kontrast `Divisi`/`Pendukung` dipisah cabang `@if` (temus impeccable
  `gray-on-color`); detektor impeccable bersih.

**Fungsi terjaga:** mesin tersembunyi oleh filter/kata kunci **tetap
mempertahankan nilai tersimpan** saat form disubmit karena barisnya tetap ada
di DOM; baris kosong melepas titik; `simpanMesinTitik` tidak berubah;
simpan semua mesin sekaligus.

**Bukti uji:** `PemetaanMesinTitikListrikTest` (2 tes / 21 asersi baru):
struktur + status + pemetaan `@selected` + label + `→`, `name`/`id`/`form`
utuh; simpan memindahkan/melepas titik. Full suite sintetis:
**1711 passed, 116 skipped, 0 failed, 8080 assertions** (373 dtk).
`npm run build` PASS. `git diff --check` PASS.

### Penyempurnaan kontras & tap target (10 Des 2026, lanjutan)

- Filter chip: `min-height` paksa 44px + kontras `text-slate-800`; penghitung
  tidak memakai `opacity`, agar teks kecil tetap WCAG AA. Tombol
  **Simpan Pemetaan** tidak memakai varian `x-button` oranye (putih di atasnya
  ~2,6:1) melainkan tombol aksi `bg-indigo-600 text-white hover:bg-indigo-700`
  (~6,1:1); icon dekoratif `aria-hidden`.
- Field pencarian & dropdown `min-height` paksa 44px + border `slate-400`;
  fokus `focus:border-indigo-500` + `focus-ring`. Label field terlihat.
- Kontras `text-slate-400` di area pemetaan dinaikkan `text-slate-500`;
  `text-amber-600` di area ini jadi `text-amber-700`; placeholder
  **Belum dipetakan** tidak memakai em dash; pill `Divisi`/`Pendukung`,
  `Daya belum diisi`, `DTF`, status `Terhubung`/`Belum dipetakan` pakai warna
  ter-render yang lolos pemeriksaan.
- `$totalTerhubung` dihitung hanya bila id titik masih ada di `$titik`
  (referensi yatim tidak dihitung "Sudah dipetakan").
- Skill diaktifkan: `impeccable`, `antislop`, `antislop-ui`, `antislop-human`,
  `antislop-layoutmobile`, `web-design-guidelines`; detektor mekanis
  impeccable bersih. Subagen **BLOCKED** (batas penggunaan gratis); inventaris
  komponen ditelusuri manual. Antislop mode diambil **during (session
  override)** karena pemilik meminta memakai skill dan perbaikan langsung.

**Verifikasi rendered (DOM, data sintetis, halaman preview lokal):** PASS
desktop & mobile container: no horizontal overflow di dalam kartu; no clipping;
semua target interaktif >=44x44 CSS px; kontras teks WCAG AA (light & dark);
rendered `name`, `id`, `value`, `form action`, `@selected`, field `mesin_titik`
tidak berubah. **Screenshot PNG** diambil lewat browser ke berkas, tetapi
**tidak bisa dilihat/diverifikasi model ini karena tidak ada input gambar**;
klaim "sudah diperiksa visual screenshot" tidak dibuat. Browser memakai
renderer halaman nyata dengan data sintetis, **bukan** DB produksi `oriondb`.

**Validasi:** `PemetaanMesinTitikListrikTest` + `GabungMesinDuplikatTest` +
`AuditTarifListrikTest` PASS sebelum full suite; `npm run build` PASS;
impeccable `detect` PASS; `git diff --check` PASS. Full suite sintetis:
**1711 passed, 116 skipped, 0 failed, 8080 assertions** (370 dtk).
