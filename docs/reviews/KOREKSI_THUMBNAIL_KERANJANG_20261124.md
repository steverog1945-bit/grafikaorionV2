# Koreksi Thumbnail Keranjang: Blok Hitam (24 November 2026)

Status: PASS (regresi JS murni). Belum diuji di browser sungguhan.

## Gejala

Saat operator mengunggah berkas desain yang **bukan** gambar yang bisa
dibuka peramban (CDR, AI, EPS, PSD, TIFF, HEIC), thumbnail di keranjang
pesanan muncul sebagai **kotak hitam pekat**, bukan kartu persuasi warna
netral dengan label ekstensi.

## Akar masalah

Canvas 2D **tidak mengenal `var(--token)`**. Baris seperti:

```js
ctx.fillStyle = 'var(--color-slate-100)';
```

dianggap nilai warna yang tidak valid, diabaikan, sehingga `fillStyle`
tetap pada nilai awalnya `#000000`. Akibatnya latar dan teks di
`buatThumbnailPlaceholder()` jadi hitam semua. Hal yang sama juga ada
di jalur rasterisasi PDF (`konteks.fillStyle = 'var(--color-white)'`) - area
transparan PDF jadi latar hitam, bukan putih.

Token yang dipakai ternyata benar: `--color-slate-100` = `#F1F5F1`,
`--color-slate-400` = `#5F7167`, `--color-slate-500` = `#4A5B53`,
`--color-white` = `#ffffff`. Cuma cara membacanya yang salah.

## Perbaikan

`resources/views/partials/image-compress-script.blade.php`:

- Fungsi baru `warnaTokenCss(namaToken, cadangan)` membaca nilai token dari
  `getComputedStyle(document.documentElement)` lalu mengembalikan warna
  sungguhan (dengan fallback bila CSS belum termuat).
- Ketiga `fillStyle` di `buatThumbnailPlaceholder()` dan dua `fillStyle`
  di jalur PDF memakai fungsi itu. Tidak ada perubahan pada alur unggah,
  kompresi, nama berkas, maupun struktur DOM keranjang.

## Bukti uji

`tests/js/canvas-token.mjs` (baru) mengekstrak fungsi langsung dari partial,
membungkus `getComputedStyle`/`document.createElement` dengan stub, lalu
memeriksa nilai `fillStyle` yang benar-benar dipakai canvas:

```
node tests/js/canvas-token.mjs
=> HASIL: PASS (6 pemeriksaan)
```

Termasuk kasus token kosong (CSS gagal dimuat) harus tetap jatuh ke
warna cadangan berbentuk `#RRGGBB`, bukan hitam.

## Batasan

- Test ini menguji logika warna, bukan tampilan piksel di browser. Perlu
  smoke test operator: unggah `.cdr` -> kartu keranjang harus berlatar
  terang dengan tulisan `CDR` berwarna abu tua.
- Hanya partial ini yang diubah. File default-thumbnail lama tidak
  dihapus dan tidak ada migrasi data.
