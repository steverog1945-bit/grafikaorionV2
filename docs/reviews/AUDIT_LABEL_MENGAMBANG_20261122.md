# Audit & Perbaikan Label Mengambang (Floating Label) — 22 November 2026

## Sumber dan batasan
- Screenshot yang dilaporkan: 415×68 px, dua kolom input mode gelap. Model tidak dapat menampilkan gambar langsung; isi dibaca lewat OCR + peta piksel: label kiri `Min (...)`, label kanan `Harga (Rp)`, nilai `0`.
- Halaman yang disebut: `/setting-harga?search=pvc&category=`. Browser agen tidak memiliki sesi login (dialihkan ke `/masuk`), sehingga render ERP asli **tidak diuji**.
- Audit dilakukan dari source: `resources/views/components/form/group.blade.php`, `resources/css/ui-refresh.css` bagian 25, dan semua pemakaian `<x-form.group ... dalam>` / `.ld-label`.

## Akar masalah
1. **Input hidden ikut terkena aturan floating label.** `group.blade.php` menyuntik `placeholder=" "` ke `<input>` pertama tanpa mengecualikan `type="hidden"`. Di sisi CSS, `.ld:has(input:not(:placeholder-shown))` dan `.ld:has(input:not([placeholder]))` juga mencocokkan input hidden. Hidden dengan nilai membuat label terkunci naik; hidden tanpa placeholder membuat label selalu naik, terlepas dari isi kolom yang terlihat.
2. **Slot bukan satu kolom tetap dipaksa floating.** Komponen hanya menolak file/checkbox/radio/select2/elemen `absolute`/`x-data`/`contenteditable`. Slot yang memuat `<div>`, `<p>`, atau `<button>` tetap dibungkus `.ld`, sehingga `.ld-label` absolut menimpa teks/tombol. Dokumentasi tabrakan ini sudah ada di `pembelian-bahan/create.blade.php:96-99`.
3. **Label tidak dibatasi lebar.** `.ld-label` tidak punya `white-space`, `overflow`, atau `max-width`. Label panjang di kolom sempit membungkus dua baris dan menimpa nilai input — gejala "label bertumpuk". Jarak label naik ke teks input juga hanya ~1px (`translateY(-11px)`, label bawah 24px vs teks mulai 25px).

## Perubahan
- `resources/views/components/form/group.blade.php`
  - Regex baru `$bukanHidden` dipakai untuk menghitung isian, menyuntik placeholder/id, dan mencari `id` target label. Input hidden tidak lagi dihitung atau disuntik.
  - Slot yang memuat elemen blok (`div`, `p`, `table`, `ul`, `ol`, `section`, `button`, `h1`–`h6`, `hr`, `fieldset`) jatuh ke label statis.
  - Label diberi `title` agar teks yang terpotong tetap bisa dibaca saat dihover.
- `resources/css/ui-refresh.css`
  - `.ld > .ld-label`: `max-width: calc(100% - 34px)`, `white-space: nowrap`, `overflow: hidden`, `text-overflow: ellipsis`.
  - Posisi label naik dari `translateY(-11px)` menjadi `translateY(-15px)`, dan padding teks input `25px 16px 7px` → `30px 16px 6px` (textarea `28px` → `32px`). Gap label–nilai naik dari ~3px menjadi 10px setelah umpan balik screenshot: "label + nilai terlalu rapat".
  - `:has(input:...)` sekarang mengecualikan `[type=hidden]`.
- `resources/views/master/setting_harga/index.blade.php`
  - Tiga `.ld` manual pada form Tambah Tier (Min/Max/Harga) diganti `<x-form.group ... dalam>` agar memakai komponen yang sudah diperbaiki, mendapat atribut `for`, dan tanda wajib konsisten. `name`, `placeholder`, `value`, `min/step`, dan `form action` tidak berubah.

## Dampak yang diketahui
5 grup dengan `dalam` otomatis memakai label statis karena slotnya memuat elemen blok:
- `kartu_stok/index.blade.php:175` dan `:181`
- `master/bahan/index.blade.php:315`
- `pembelian-bahan/create.blade.php:82`
- `waste/create.blade.php:43`

Seluruh perubahan CSS bersifat global (desktop ikut terpengaruh); tidak ada perubahan di dalam `@media` mobile. Tidak ada `id`, `name`, `form action`, atau event handler JS yang diubah.

## Validasi
- **PASS** — `php -l` pada blok PHP `group.blade.php`.
- **PASS** — 4 kasus simulasi logika komponen: hidden sebelum input terlihat, input tanpa placeholder, slot memuat `div`+tombol, select biasa.
- **PASS** — `npm run build` (Vite 7.3.8). Satu warning lama `Invalid dangling combinator` di selector brand theme, sudah ada sebelum perubahan ini.
- **PASS** — bundle `app-DoYm9S6A.css` memuat `max-width:calc(100% - 34px)`, `white-space:nowrap`, `text-overflow:ellipsis`, `padding:30px 16px 6px!important`, `translateY(-15px)`, dan selektor `:has(input:not([type=hidden])...)`; tidak ada lagi `translateY(-11px)`/`-13px`.
- **PASS** — pengukuran DOM dengan stylesheet asli aplikasi (`/public/build/assets/app-DoYm9S6A.css`) pada halaman `/masuk`: kolom kosong label di `top:19` tanpa transform; kolom berisi label di `top:4`, bawah `20`, teks mulai `30` → **gap 10px**; label panjang tetap satu baris (`clientWidth 126`, `scrollWidth 324` → ellipsis); hidden bernilai tidak mengunci label. Tinggi input tetap 58px.
- **NOT TESTED** — render ERP asli `/setting-harga` (butuh login), rangkaian tes Laravel/Feature, dan uji transaksi. Tidak ada Artisan, migrasi, atau akses DB yang dijalankan.

## Status
Produksi, `.env`, `oriondb`, kredensial, dan server tidak disentuh. Merge/deploy tidak dilakukan. Push tidak dilakukan karena branch aktif `sync/xampp-hybrid-t4a-20261116` tidak memiliki upstream dan bukan feature branch yang ditunjuk eksplisit untuk tugas ini.
