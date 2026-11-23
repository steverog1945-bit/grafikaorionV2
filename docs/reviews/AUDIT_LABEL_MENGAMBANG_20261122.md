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

## Gelombang 2 — 23 November 2026

Audit lanjutan atas 71 `<div class="ld">` manual (di luar 277 pemakaian `<x-form.group>`) menemukan dua cacat sisa yang tidak tertangkap gelombang 1.

### 1. Select2 di dalam `.ld` saling menimpa
`konsumen-deposit/index.blade.php:158` dan `:204` membungkus select2 (Konsumen) dengan `.ld`. Select2 menyembunyikan `<select>` asli dan menggantinya dengan `span.select2-selection`, sehingga aturan `.ld select { height:58px; padding-top:30px }` tidak mengenai kotak yang terlihat. Hasil pengukuran sebelum perbaikan: kotak select2 tetap **38px**, label mengambang di `4–20px`, teks pilihan di `9–29px` — **bertumpuk ±11px**.

Perbaikan di `resources/css/ui-refresh.css` (masih di bagian 25, setelah aturan `.ld select`):
- `.ld .select2-container--default .select2-selection--single` → tinggi 58px, radius 16px, latar `#FAFBF9`, `display:flex; align-items:flex-end`.
- `.select2-selection__rendered` → 15px/20px, padding `0 40px 10px 16px` agar teks duduk di bawah label.
- Panah select2 dipusatkan (`height:100%; top:0; right:12px`, `b` di `top:50%`).
- Placeholder select2 transparan sampai fokus/terbuka (`#a1a1aa`), sama seperti placeholder isian native.
- Fokus/terbuka: latar putih, border `#c7c7cf`, ring `rgba(79,70,229,.12)` — identik dengan isian native.
- Mode gelap: latar `#232327`, teks `#f4f4f5`.

### 2. Label nyasar di tab Finishing `master/produk`
`master/produk/index.blade.php` menaruh `<label class="ld-label" for="temp_rumus">Cara Hitung Pemakaian</label>` di panel **Finishing**, padahal `#temp_rumus` adalah select di panel **Bahan Baku**. Label itu juga berada di luar `.ld`, jadi tampil sebagai teks lepas di bawah select finishing. Label dipindahkan ke `div.ld` milik `#temp_rumus` (`:302`); panel finishing tetap memakai label statis "Pilih Finishing" yang sudah ada. Tidak ada `id`/`name`/handler yang berubah.

### Validasi gelombang 2
- **PASS** — `npm run build` (Vite 7.3.8), bundle `app-bbHmipr9.css`.
- **PASS** — pengukuran DOM dengan CSS build asli di `/masuk`, viewport 340px: kotak select2 **58px**, radius 16px, label `4–20px`, teks `26.7–56.7px` → **tidak bertumpuk** (gap 6.7px); isian native tetap 58px dengan label `4–20px`.
- **PASS** — state: placeholder select2 `rgba(0,0,0,0)` saat diam, `#a1a1aa` saat fokus; latar `#FAFBF9` → `#ffffff` saat fokus; dark mode `#232327` + teks `#f4f4f5`.
- **PASS** — `git diff --check` bersih.
- **NOT TESTED** — render ERP asli `master/produk` dan modal `konsumen-deposit` (butuh sesi login); perilaku select2 yang diinisialisasi JS pada halaman asli (pengukuran memakai markup select2 yang identik dengan keluarannya, bukan inisialisasi jQuery).
- Tidak ada perubahan di dalam `@media` mobile; aturan baru berlaku global karena `.ld` memang gaya formulir bersama. Aturan mobile lama (`select2 34px` di `mobile-all-modules.css`) kalah spesifisitas (2 kelas vs 3 kelas), jadi `.ld` tetap 58px di mobile — sama dengan isian `.ld` lain di mobile.

## Gelombang 3 — 23 November 2026 (keputusan owner: aktifkan floating)

### Masalah
Regex di `components/form/group.blade.php` hanya menghitung dan menyuntik atribut ke tag HTML mentah (`<input>`, `<select>`, `<textarea>`). Isian yang ditulis sebagai Blade component (`<x-form.input>`, `<x-form.select>`) tidak terhitung, sehingga `<x-form.group label="..." dalam>` diam-diam jatuh ke label statis.

### Perubahan
- `$tag` sekarang menerima `(?:x-form\.)?(?:input|select|textarea)` dan dipakai untuk menghitung isian serta mencari/menyuntik `id`.
- Placeholder disuntik dengan `preg_replace_callback` agar nama tag (`input` vs `x-form.input`) tetap utuh; komponen meneruskan atribut via `$attributes->merge()`.
- Deteksi `id` memakai grup tangkap ke-2 karena grup ke-1 sekarang berisi nama tag.
- Pengecualian lama tetap berlaku: `type=hidden`, file/checkbox/radio/color/range, select2, ikon/awalan (`span`, `i`, `absolute`, `x-data`, `contenteditable`), dan elemen blok → tetap label statis.

### Dampak
Dari 276 pemakaian `<x-form.group>`, 217 memakai `label` + `dalam`:
- 44 sudah memakai label mengambang sebelumnya (isian tag mentah).
- **155 berubah dari statis ke mengambang** (mayoritas `master/*`, `finishing`, `jasa-jahit`, `pembelian-bahan`, `pengaturan`, `quotation`, dll.).
- Sisanya tetap statis karena pengecualian yang memang disengaja.

Perubahan hanya di satu file komponen; tidak ada `id`, `name`, `form action`, handler JS, route, atau model yang diubah secara manual. Atribut `id`/`placeholder` yang disuntik bersifat turunan dan diteruskan ke elemen asli.

### Validasi gelombang 3
- **PASS** — 9 kasus simulasi logika komponen (eval langsung dari blok `@php` file komponen): input mentah ber-id, `x-form.input` tanpa/id/placeholder, `x-form.select`, hidden + `x-form.input`, slot `div`, select2, textarea.
- **PASS** — inventory diff sebelum/sesudah: 155 grup berubah status, 44 tidak berubah, tidak ada grup yang berubah dari floating ke statis.
- **PASS** — tidak ada slot pada 155 grup yang memakai `:id=` / `:placeholder=` terikat (risiko atribut ganda); 16 field tanggal sudah memiliki aturan label-naik-khusus di CSS.
- **NOT TESTED** — render ERP asli untuk 155 form (butuh sesi login). Dampak visual yang diharapkan: field berubah dari kotak 38px berborder ke kotak 58px latar `#FAFBF9` mengikuti gaya `.ld` yang sudah dipakai `setting_harga`.
