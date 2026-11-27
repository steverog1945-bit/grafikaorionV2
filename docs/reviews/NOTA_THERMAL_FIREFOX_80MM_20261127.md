# Nota thermal: kertas salah keluar di PC kasir ORIONGRAFIKA03 (Firefox)

Tanggal: 27 November 2026

## Gejala

Operator ORIONGRAFIKA03 memakai **Firefox**. Saat mencetak nota thermal, kertas yang keluar
bukan 80 mm (default printer/A4). Setting printer tidak bisa diubah dari PC tersebut.

## Akar masalah

`resources/views/partials/print-style.blade.php` menulis aturan cetak:

```css
@page { size: 80mm auto; margin: 0; }
```

Nilai `80mm auto` **tidak valid** menurut grammar descriptor `@page`:

- Spesifikasi CSS Paged Media: `size = <length>{1,2} | auto | <page-size> [portrait|landscape]`.
  Satu `<length>` tidak boleh digabung dengan `auto`.
- Implementasi Gecko (Firefox) mengonfirmasi hal ini. `PageSize::parse`
  (`servo/components/style/values/specified/page.rs`) hanya menerima:
  `<page-size> [orientasi]`, `[orientasi] <page-size>`, `Size2D<NonNegativeLength>`, atau `auto`.
  `Size2D::parse_with` hanya menerima satu atau dua `<length>`.
- Stylo memaksa seluruh nilai declaration habis terparse (`expect_exhausted()` di
  `properties/declaration_block.rs`), sehingga token `auto` yang tersisa membuat
  **seluruh deklarasi dibuang**.

Akibatnya Firefox mengabaikan ukuran halaman dan mengirim job cetak dengan ukuran kertas
default printer. Sebagian browser lain lebih longgar memparse bentuk ini, sehingga gejala
tidak selalu muncul di luar Firefox.

## Perubahan

`resources/views/partials/print-style.blade.php`:

1. Di dalam `@media print`, ukuran halaman thermal ditulis lebih dulu dengan nilai valid
   `size: 80mm 200mm; margin: 0;`. Ini yang dipakai Firefox.
2. Aturan `size: 80mm auto` tetap ditulis setelahnya sebagai progressive enhancement untuk
   browser yang menerimanya, supaya tinggi halaman mengikuti isi struk dan kertas kontinu
   tidak ter-feed sampai 200 mm.
3. `.print-header img` diberi `max-width: 100%` supaya logo berbentuk banner lebar tidak
   mendorong `.sheet` melebihi lebar kertas.

Format `a4` dan `continuous` tidak berubah (`size: auto`). Tidak ada perubahan pada
form action, `id`/`name`, handler JS, business logic, stok, jurnal, route, atau konfigurasi.

## Validasi

- PASS: `BladeCompiler::compileString()` berhasil; compiled view lolos `php -l`.
- PASS: render compiled view dengan `$format = thermal` menghasilkan
  `@page { size: 80mm 200mm; margin: 0; }` diikuti `@page { size: 80mm auto; }`.
- PASS: render `$format = a4` dan `continuous` tetap menghasilkan `@page { size: auto; margin: 0; }`.
- PASS: `git diff --check` bersih untuk berkas ini.
- NOT TESTED: cetakan fisik di printer thermal ORIONGRAFIKA03. Tidak ada akses ke PC kasir,
  printer, atau lingkungan Laravel produksi dari agen ini.
- NOT TESTED: Firefox versi terpasang di ORIONGRAFIKA03 belum dicek. Perbaikan bergantung pada
  Firefox yang menghormati `@page size` (didukung se Firefox 95).

## Yang perlu dilakukan operator

1. Deploy perubahan `print-style.blade.php` ke lingkungan yang dipakai ORIONGRAFIKA03.
2. Buka nota thermal di Firefox, tekan Ctrl+P, pastikan **Paper size** di panel cetak
   menunjukkan 80 mm (bukan A4) sebelum mencetak.
3. Cetak satu nota uji dan konfirmasi lebar kertas serta tidak ada teks yang terpotong.

Jika panel cetak Firefox tetap menampilkan A4 walaupun CSS sudah benar, maka pembatasnya ada
di driver printer Windows (paper size terkunci). CSS tidak dapat menimpa driver yang terkunci;
pada kondisi itu paper size harus diubah di Windows Print Preferences oleh operator yang
memiliki hak, atau nota dicetak lewat agent spooler ESC/POS terpisah.

## Risiko

- Tinggi halaman tetap 200 mm di Firefox. Untuk struk yang pendek, printer dengan auto-cutter
  dapat mengeluarkan sedikit kertas kosong tambahan. Lebar kertas tetap 80 mm.
- Perubahan ini memengaruhi semua dokumen thermal yang memakai `partials/print-style.blade.php`
  (nota kasir, closing kas, SPK, Jersey), sesuai dengan paper 80 mm yang sama.

## Produksi

TIDAK DISENTUH. Tidak ada akses ke `.env`, database, kredensial, server, atau backup produksi.
Tidak ada merge atau deploy yang dilakukan oleh agen ini.
