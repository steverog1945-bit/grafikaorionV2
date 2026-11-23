# Keterbacaan font cetak thermal

Tanggal: 23 November 2026
Permintaan pemilik: font di struk thermal kurang terbaca, kemungkinan terlalu kecil.

## Ukuran sebelum perubahan (thermal)

Font: `Consolas, Verdana, "Courier New", monospace` (dipaksa `!important`, `partials/print-style.blade.php:56-61`).
Monospace dipertahankan supaya kolom angka sejajar.

| Bagian | Sebelum | Sesudah |
|---|---:|---:|
| Badan halaman | 11px (≈8,25 pt) | **13px (≈9,75 pt)** |
| Nama toko (`h1`) | 13px | **15px** |
| Alamat perusahaan | 9.5px | 11px |
| Judul dokumen | 10px | 11px |
| Isi tabel | 11px | 13px |
| Header tabel (`th`) | 10.5px | 11px |
| Baris total | 12px | 14px |
| Badge status, catatan, tanda tangan, catatan kaki | 9.5–10px | 11px |
| Nota kasir — isi | 12px | 13px |
| Nota kasir — "(kembali …)" | 9px | 11px |
| Nota kasir — label "Diterima" | 11px | 11px (tetap) |
| Ringkasan Jersey — isi | 12px | 13px |
| SPK — nama item daftar kerja | 13px | 13px (tetap) |
| SPK — keterangan item | 11.5px | 12px |
| SPK — qty/status inline | 11px | 12px |
| SPK — label TRX & caption QR | 10px / 9px | 11px / 11px |
| SPK — info nota/header (font) | 11–12px | 13px (warisan `print-style`, tanpa override kecil) |

Semua nilai di atas **hanya untuk `$format === 'thermal'`**. Format A4 dan `continuous` tidak berubah satu pun.

## Tindak lanjut SPK (23 November 2026)

Dokumen SPK memakai `partials/print-style.blade.php` yang sudah naik ke 13px, tetapi punya override
sendiri yang masih menyisakan teks 9–11.5px. Sekarang override thermal-nya disamakan dengan aturan struk:

- `spk/_spk-sheet.blade.php` — label `TRX…` 10px → 11px, caption "Scan dengan kamera HP…" 9px → 11px.
- `spk/print-semua.blade.php` — `.item-daftar .meta` 11.5px → 12px, `.meta-inline` 11px → 12px,
  label `TRX…` 10px → 11px, caption "Scan: semua item nota" 9px → 11px.
- Cabang A4 mempertahankan 10px/9px/12px/11.5px persis seperti semula.
- `spk/print-lengkap.blade.php` tidak diubah: memakai `partials/spk-print-style.blade.php` dan
  dipanggil dengan format `lengkap`, bukan `thermal`.

## Tata letak SPK thermal: rata kiri bertitik dua & baris lebih rapat

Permintaan lanjutan pemilik: pada cetak thermal daftar SPK, pasangan **nama/tanggal** (dan semua
field info lainnya) mengikuti pola nota — label rata kiri, titik dua, lalu nilainya. Selain itu
jarak atas/bawah tulisan dirapatkan supaya lebih banyak item muat di kertas 80mm.

- `partials/print-style.blade.php` — aturan `.info-titik td.l` (label 30%, `nowrap`) dan
  `.info-titik td.t` (titik dua, 12px) **hanya aktif di thermal**. Blok `body.spk-rapat`
  merapikan `line-height` 1.3, padding sel 1.5px, margin header/divider/catatan/paragraf.
- `spk/print-semua.blade.php` — tabel info (No. Nota, Tanggal, Konsumen, Jumlah Item) memakai
  3 kolom `label | : | nilai` saat thermal; A4 tetap 2 kolom rata kanan. Item daftar: margin
  bawah 4px → 2px, `line-height` 1.25, blok QR 6px/2px → 4px/1px.
- `spk/_spk-sheet.blade.php` — dua tabel info (identitas SPK dan Nama File/Produk/Ukuran/Qty)
  memakai pola yang sama saat thermal. Baris finishing/URGENT memakai `colspan` 3 di thermal,
  2 di A4. Blok QR 8px → 5px, caption 2px → 1px.
- `spk/print.blade.php` dan `spk/print-semua.blade.php` — `<body class="spk-rapat">` supaya
  perapatan hanya kena dokumen SPK, bukan nota/Jersey.
- Label "Tanggal Order" disingkat jadi "Tanggal" **hanya di cabang thermal** agar muat di
  kolom label 30%; A4/continuous mempertahankan "Tanggal Order".

## Alasan

- Printer thermal merender 1-bit (hitam/putih). Teks kecil dengan bobot tebal pecah jadi titik-titik;
  yang benar adalah **memperbesar**, bukan mempertebal. Bobot tetap 400/500, letter-spacing tetap normal,
  dan semua teks nota sudah dipaksa hitam pekat sejak sebelumnya.
- 12px CSS ≈ 9 pt, di batas bawah keterbacaan struk. 13px ≈ 9,75 pt memberi tepi huruf lebih utuh.
- Tidak ada teks di bawah 11px lagi di jalur thermal.
- 80mm ≈ 302px. Consolas 13px muat ≈39 karakter/baris; 14px cuma ≈36. Karena itu badan dibatasi 13px
  agar nama item (yang memakai ellipsis) tidak makin terpotong.

## File diubah

- `resources/views/partials/print-style.blade.php` — ukuran thermal bersama, aturan `.info-titik`, dan scoped `.spk-rapat`.
- `resources/views/kasir/print_nota.blade.php` — isi nota 13px; "(kembali …)" 9px → 11px via kelas `.kembalian` (tidak mengubah `id`/`name`/handler).
- `resources/views/jersey/orders/print.blade.php` — ringkasan Jersey 12px → 13px.
- `resources/views/spk/_spk-sheet.blade.php` — info `label : nilai`, colspan dinamis, label TRX & caption QR thermal 11px, QR lebih rapat.
- `resources/views/spk/print-semua.blade.php` — tabel info `label : nilai`, meta/qty 12px, item dan QR lebih rapat.
- `resources/views/spk/print.blade.php` — class `spk-rapat` pada `<body>`.

## Validasi

- PASS: `git diff --check` bersih.
- PASS: 208 file Blade berhasil di-compile (`BladeCompiler`) dan hasilnya lolos `php -l` (0 gagal).
- PASS: diff menunjukkan semua cabang non-thermal (`A4`, `continuous`) tetap bernilai sama.
- PASS: render ERP asli (read-only via browser) — `/spk/nota/686/print/thermal` menampilkan
  `Consolas 13px`, baris `No. Nota : ORG-20261121-020`, `Tanggal : 21/11/2026 14:41`,
  item 13px dengan margin bawah 2px; `/spk/841/print/thermal` menampilkan `Nama File : …`
  dan `Tanggal : …`, QR margin 5px, line-height 16.9px (1.3).
- PASS: `/spk/841/print/normal` masih 12px, line-height 18px, 2 kolom rata kanan dengan
  label "Tanggal Order" — A4 tidak berubah.
- NOT TESTED: cetakan fisik dari printer thermal 80mm (tidak ada printer yang tersedia di agen).
- BLOCKED: akses DB produksi dilarang; tidak ada lingkungan sintetis aktif.

Perlu uji cetak nyata di kertas 80mm oleh operator untuk memastikan panjang struk masih muat dan nama item tidak terlalu banyak terpotong.
