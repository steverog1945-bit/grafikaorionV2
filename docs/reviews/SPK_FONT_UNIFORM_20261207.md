# Print SPK Jersey: Font Size Seragam 13px

Tanggal: 7 Desember 2026
Branch: `feat/fls280-finishing-v2`
Lingkungan uji: DB sintetis `percetakan_erp_audit_fix_testing`, MariaDB
10.4.32 port 3307. Tidak menyentuh produksi.

## Scope
Koreksi pengguna: ukuran font **print SPK Jersey** (bukan laporan kasir
"Rincian Pesanan"). Seragamkan font size **rincian pesanan nama, tanggal,
quantity, dan yang lainnya** di `resources/views/jersey/orders/_spk-sheet`,
`spk-print`, `spk-print-semua`, `resources/views/partials/spk-print-style`.
Tidak mengubah isi data, total, print toolbar selain menghapus inline size,
atau perubahan print SPK sebelumnya.

## Perubahan
- Base `.sheet` sudah `font-size:13px`. Seluruh override `font-size` di
  dalam `.sheet` kini **13px**, termasuk:
  - hero `nama_barang`, `Pemesan`, `Tim`, `Tanggal Masuk`, `Tanggal Beres`,
    `Desainer`, `Status Desain`, `Total Qty`;
  - `Rincian Ukuran`, chip ukuran + quantity + total;
  - `Daftar Nama & Nomor Punggung` + `Qty` per hari/order jersey, `Nama`,
    `No. Punggung`, `Ukuran`, `Gender`, `Lengan`, `Kerah`, `Susulan`,
    `Barang`, `Spek`;
  - `Estimasi Kebutuhan Bahan`, totals, kolom lainnya;
  - footer + signature + topbar + kertas A5.
- **A5 removed shrink:** `.sheet.kertas-a5 table... font-size:10px` dihapus;
  `.size-chips ... font-size:11px` dihapus; tetap hanya padding diperrapat.
  Tidak ada `@media print` reduction khusus. `skala` 70-100 toolbar
  menyusut/menyamakan semua proporsional lewat `zoom`; pilihan kertas tidak
  mengubah font di dalam sheet. Fit-to-page eksternal di browser bisa
  menyamakan tetap proporsional tapi di luar kontrol CSS.
- **Removed inline:** `(susulan)` di `spk-print-semua` tidak lagi
  `style="font-size:11px;"`.
- **Conditional placeholder:** `.hero-thumb .placeholder strong` + `small`
  dipaksa `font-size:13px`; bobot huruf tidak diubah. Gambar `x-thumb-berkas`
  `iconSize`,`extSize` ikut tetap 13px bila FontAwesome/Tailwind tidak
  tersedia; dengan app layout browser icon inside component juga tidak
  mengatur font-size pada parent `<small>`. Font-size `.print-toolbar`
  di layar (11/12/13px) dikecualikan karena hanya screen + `.no-print`.
- `<h1>`, `<p>`, `<span>`, `<td>`, `<th>`, `<pre>`, `<strong>`, `<small>`
  di dalam `.sheet` tidak memakai user-agent size berbeda karena selector
  project memberi `font-size`; `strong` hanya bobot; `small` placeholder
  dipaksa.

## Verifikasi nyata
- `php vendor/bin/phpunit tests/Feature/JerseySpkCetakTest.php`
  **13 test, 119 assertion PASS**; `SpkCetakMultiItemTest`, `SpkLengkapTest`,
  `OpsiCetakTest`, `JerseySpkCetakTest` **24 test, 193 assertion PASS**;
  `JerseySpkCetakTest` after final test **13 test, 119 assertion PASS**;
  `Laporan...` unrelated.
- Browser real render check: dump HTML dirender route SPK server + injeksi
  gambar contoh; computed style `getComputedStyle` diukur **A4/A5/F4**;
  varians **143 text node per varian semua `13px`** sebelum reset tambahan
  placeholder. Render SPK tests + print PDF geometry sebelumnya lulus;
  foto render placeholder non-displayable **NOT TESTED**.
- `git diff --check`, PHP lint, Blade render tests.
- Suite penuh sebelum trim doc; full suite **1672 passed, 116 skipped,
  7778 assertions, exit 0**. Targeted suites juga PASS. Full suite termasuk
  perubahan font + laporan; trim dokumen tidak mengubah kode.

## Yang belum diuji
- Print fisik Epson L120 — **BLOCKED**.
- `window.print()` screenshot browser + print-media `print` computed style
  setelah final reset placeholder — **NOT TESTED**; `getComputedStyle`
  screen check + print render sebelumnya tidak menjamin print-media shot
  akhir.
- Placeholder berkas CDR/AI/EPS render + print `<small>`/`<strong>` —
  **NOT TESTED**.
- `skala` <100 + Fit to page fisik + Safari — **NOT TESTED**.
