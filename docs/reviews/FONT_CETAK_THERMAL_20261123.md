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

## Alasan

- Printer thermal merender 1-bit (hitam/putih). Teks kecil dengan bobot tebal pecah jadi titik-titik;
  yang benar adalah **memperbesar**, bukan mempertebal. Bobot tetap 400/500, letter-spacing tetap normal,
  dan semua teks nota sudah dipaksa hitam pekat sejak sebelumnya.
- 12px CSS ≈ 9 pt, di batas bawah keterbacaan struk. 13px ≈ 9,75 pt memberi tepi huruf lebih utuh.
- Tidak ada teks di bawah 11px lagi di jalur thermal.
- 80mm ≈ 302px. Consolas 13px muat ≈39 karakter/baris; 14px cuma ≈36. Karena itu badan dibatasi 13px
  agar nama item (yang memakai ellipsis) tidak makin terpotong.

## File diubah

- `resources/views/partials/print-style.blade.php` — ukuran thermal bersama.
- `resources/views/kasir/print_nota.blade.php` — isi nota 13px; "(kembali …)" 9px → 11px via kelas `.kembalian` (tidak mengubah `id`/`name`/handler).
- `resources/views/jersey/orders/print.blade.php` — ringkasan Jersey 12px → 13px.
- `resources/views/spk/_spk-sheet.blade.php` — label TRX & caption QR thermal 11px.
- `resources/views/spk/print-semua.blade.php` — meta/qty 12px, label TRX & caption QR thermal 11px.

## Validasi

- PASS: `git diff --check` bersih.
- PASS: 208 file Blade berhasil di-compile (`BladeCompiler`) dan hasilnya lolos `php -l` (0 gagal).
- PASS: diff menunjukkan semua cabang non-thermal (`A4`, `continuous`) tetap bernilai sama.
- NOT TESTED: cetakan fisik dari printer thermal dan render ERP asli. Tidak ada printer/DB uji yang tersedia di agen.
- BLOCKED: akses DB produksi dilarang; tidak ada lingkungan sintetis aktif.

Perlu uji cetak nyata di kertas 80mm oleh operator untuk memastikan panjang struk masih muat dan nama item tidak terlalu banyak terpotong.
