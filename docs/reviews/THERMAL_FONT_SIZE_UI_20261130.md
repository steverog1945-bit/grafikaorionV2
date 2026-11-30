# UI Nota Thermal: ukuran font dapat diubah dari Pengaturan Aplikasi

## Status

SELESAI untuk implementasi yang diminta. Tidak ada perubahan business logic, transaksi, stok, jurnal, route, atau RBAC. Perubahan hanya menambah pengaturan tampilan nota.

## Perubahan

- `database/migrations/2026_11_30_120000_add_font_size_nota_to_app_settings.php`
  - Menambah kolom `font_size_nota` dengan guard `hasColumn`; default disesuaikan ke 12 px.
- `app/Models/AppSetting.php`
  - `font_size_nota` ditambahkan ke fillable.
  - `current()` memakai `Schema::hasColumn()` untuk `qris_path` dan `font_size_nota`, sehingga halaman pengaturan tidak 500 bila kolom belum termigrasi.
- `app/Http/Controllers/SettingAplikasiController.php`
  - Validasi `font_size_nota` (11,12,13,14,15).
  - `update()` menyimpan `font_size_nota` hanya bila kolom tersedia (guard migrasi).
  - `previewNota()` membaca query `fontsize`, sanitasi footer, dan memakai data contoh statis.
- `resources/views/pengaturan/aplikasi.blade.php`
  - Dropdown Ukuran Font Nota pada tab Nota.
  - Preview mengirim parameter `fontsize`.
  - Lebar iframe continuous diset 240 mm (24 cm), bukan 190 mm.
- `resources/views/kasir/print_nota.blade.php`
  - Semua teks nota memakai satu ukuran font dari setting (`$fontSizeNota`).
  - Default 12 px, `line-height: 1.3`.
  - Baris harga tier memakai `!empty($item->harga_tier)` supaya preview yang tidak mengirim field itu tidak memicu `ErrorException`.
  - Continuous form: padding rincian barang lebih lebar; lebih lebar lagi bila hanya 1 item (`nota--single`).
- `resources/views/partials/print-style.blade.php`
  - Continuous form memakai `@page size: 240mm 140mm` (24 x 14 cm) dan `.sheet max-width: 240mm`.
- `resources/views/partials/spk-print-style.blade.php`
  - Semua `font-size` dinormalisasi ke 13px agar SPK thermal tidak memakai ukuran font berbeda.

## Validasi staging terisolasi

- PASS — `php artisan migrate --force` pada DB sintetis 3307 (`percetakan_erp_testing`).
- PASS — `php artisan view:clear && php artisan view:cache`.
- PASS — `php -l` pada controller, model, dan view yang diubah.
- PASS — `git diff --check`.
- PASS — `GET /pengaturan-aplikasi/preview-nota` HTTP 200 untuk format `continuous`, `thermal`, dan `a4`; tidak ada `Undefined property`, `SQLSTATE`, `Whoops`, atau `ErrorException`.
- PASS — preview continuous mengandung `240mm` dan `line-height: 1.3`.
- PASS — `POST /pengaturan-aplikasi` HTTP 200 dengan `font_size_nota=12`; nilai tersimpan dan dropdown menampilkan `12 px selected`.
- PASS — `JerseyOrderHttpTest` 15/15 dan filter `Jersey` 101/101 (dari commit sebelumnya pada branch ini).

## Catatan staging

Server 8006 masih mengarah ke worktree lama `grafikaorionV2-kelola-kas`, jadi bukan source branch ini. Server 8007 yang dibuat singkat tanpa sengaja jatuh ke DB default `grafikaorionv2` karena env override tidak terbawa; server itu sudah dihentikan. Verifikasi final memakai server 8008 dengan router yang men-set env DB eksplisit ke `127.0.0.1:3307` / `percetakan_erp_testing`.

## Lanjutan 30 November 2026 — nama file dipangkas & preview continuous

Permintaan lanjutan: nama file panjang dipotong dengan elipsis (bukan turun baris) pada nota thermal, daftar SPK, dan SPK thermal; preview ikut menampilkan harga tier; preview continuous terlalu kecil/terpotong.

### Perubahan tambahan

- `app/Http/Controllers/SettingAplikasiController.php`
  - Data contoh `previewNota()` kini memiliki `harga_tier`: `75.150 / m2` dan `10.000 / pcs`, supaya baris harga satuan benar-benar terlihat di preview.
- `resources/views/pengaturan/aplikasi.blade.php`
  - Memperbaiki tag `<img id="preview-logo">` yang kurang `>` dan membuat panel nota bersarang di tab `umum` yang tersembunyi (lebar terhitung 0 px). Ini penyebab utama preview continuous tampil sangat kecil/terpotong.
  - Panel preview diperlebar menjadi 45% (form 55%), tinggi maks 82vh, dan scroll horizontal diaktifkan.
  - Lebar preview dihitung saat runtime dari lebar panel, termasuk padding `body` print-style (16 px thermal, 32 px format lain), sehingga kertas 240 mm tidak terpotong 32 px di tepi kanan.
  - Tinggi iframe/wrapper dihitung ulang memakai `documentElement.scrollHeight`, `requestAnimationFrame`, dan `setTimeout` 150 ms (gambar/QR yang selesai belakangan tidak memotong isi).
  - Tombol **Muat** (fit) dan **100%** (ukuran asli) ditambahkan; listener `resize` menyusun ulang preview.
- `resources/views/spk/index.blade.php` dan `resources/views/produksi/index.blade.php`
  - Kolom nama file memakai ellipsis + `title` untuk nama lengkap; `min-width:0` ditambahkan pada sel supaya pemotongan bekerja juga saat tabel berubah menjadi grid di mobile.
- `resources/views/partials/print-style.blade.php`
  - `.judul` pada SPK thermal (`body.spk-rapat .identitas-kerja .judul`) kini `display:block`, `max-width:100%`, `overflow:hidden`, `text-overflow:ellipsis`, `white-space:nowrap`.
- `resources/views/spk/_spk-sheet.blade.php`
  - Judul SPK thermal diberi `title="{{ $detail->nama_file }}"` sebagai tooltip nama lengkap.
- `resources/views/spk/print-semua.blade.php`
  - Daftar SPK thermal: nama file dibungkus `.nama-file` dengan ellipsis; qty/status tetap utuh.
  - Daftar SPK non-thermal: tabel memakai `table-layout:fixed` dan sel nama memakai ellipsis tanpa mengubah lebar kolom 64%.

### Validasi lanjutan

- PASS — `php artisan view:clear && php artisan view:cache` setelah perubahan terakhir.
- PASS — `php -l app/Http/Controllers/SettingAplikasiController.php`.
- PASS — `git diff --check` (hanya peringatan normalisasi CRLF pada `print-style.blade.php`, bukan error whitespace).
- PASS — `GET /pengaturan-aplikasi/preview-nota?format=continuous...` HTTP 200; tidak ada `Undefined property`, `SQLSTATE`, `Whoops`, atau `ErrorException`.
- PASS — preview mengandung `75.150 / m2`, `10.000 / pcs`, `240mm`, `line-height: 1.3`, dan CSS ellipsis.
- PASS — `POST /pengaturan-aplikasi` HTTP 200; dropdown masih menampilkan `12 px selected`.
- PASS — DOM browser staging: panel preview 912 px, mode Muat holder 872 px dengan `scale(0.928568)` dan tidak melewati panel; mode 100% holder 939 px dengan scroll horizontal (`scrollWidth 971 > clientWidth 904`); tidak ada error console.
- PASS — cached compiled view mengandung aturan ellipsis untuk `spk-work-name`, `produksi-work-name`, `.identitas-kerja .judul`, `.nama-file`, dan `.daftar-table td.nama-file`.
- PASS — `GET /spk` dan `GET /produksi` HTTP 200 tanpa error server.
- NOT TESTED — tampilan baris SPK/produksi dengan nama file sangat panjang: DB sintetis tidak memiliki row SPK aktif, jadi verifikasi hanya sampai source dan compiled view.
- NOT TESTED — cetak fisik continuous 24 x 14 cm pada printer kasir.

## Perbaikan continuous form — orientasi & font dot-matrix

Permintaan: continuous form tercetak portrait, font kurang jelas di printer dot, dan perlu cara print dari kasir/administrator. Perubahan sengaja hanya menyentuh format `continuous`; thermal, A4, SPK, closing, dan Jersey tidak diubah.

### Perubahan

- `resources/views/partials/print-style.blade.php`
  - `@page` continuous sekarang `size: 240mm 140mm landscape; margin: 0;` — lebar 24 cm, tinggi 14 cm, dengan kata kunci `landscape` untuk driver yang mengabaikan urutan dimensi.
  - Blok font khusus continuous ditambahkan: `"Courier New", Consolas, "Lucida Console", monospace`, teks hitam pekat, garis solid, judul 17 px bold, alamat/judul dokumen 12 px semi-bold, header tabel dan total bold. Hanya aktif saat `$format === 'continuous'`.
- `app/Http/Controllers/Kasir/KasirController.php`
  - `printOpsi()` kini mengirim `fontSizeNota` ke view saat format `continuous`, sehingga Ukuran Font dari Pengaturan Aplikasi benar-benar dipakai saat cetak kasir sungguhan, bukan hanya di preview. Thermal/A4 sengaja tidak dikirim supaya tidak berubah dari baseline.
- `resources/views/kasir/print_nota.blade.php`
  - Di blok continuous saja: `line-height: 1.35`, header nota lebih tebal, header tabel/ringkasan tebal, garis hitam solid, padding item tetap lebar (termasuk kasus 1 item).
  - Penanda `no-print` di atas tombol Cetak: mengingatkan operator untuk memilih kertas 24 x 14 cm, orientasi Landscape, margin 0. Penanda ini tidak ikut tercetak.

### Cara print continuous form

1. Administrator buka **Pengaturan Aplikasi → tab Nota → Format Cetak Nota → Continuous Form → Simpan**.
2. Kasir buka **Monitoring Kasir** (`/kasir/monitoring`) lalu klik **Cetak Nota** pada transaksi; atau **Kelola Kas** lalu ikon cetak ulang nota. Administrator juga bisa dari **Penjualan → Riwayat/detail nota → Cetak nota**.
3. Semua tombol itu membuka `/kasir/print-opsi/{id}` di tab baru. Format diambil dari pengaturan global, jadi kasir tidak perlu memilih format tiap kali.
4. Di halaman nota klik tombol **🖨️ Cetak**, lalu di dialog cetak pilih printer dot-matrix, kertas **24 x 14 cm**, orientasi **Landscape**, margin **0**. (Thermal auto-print; continuous sengaja tidak auto-print supaya operator sempat memeriksa orientasi/printer.)

### Validasi

- PASS — `php artisan view:clear && php artisan view:cache`.
- PASS — `php -l resources/views/kasir/print_nota.blade.php`.
- PASS — `git diff --check` (hanya peringatan normalisasi CRLF).
- PASS — preview continuous HTTP 200 tanpa error server.
- PASS — HTML preview mengandung `240mm 140mm landscape`, `Courier New`, `font-weight: 700`, tier `75.150 / m2` dan `10.000 / pcs`, serta pengingat orientasi cetak.
- PASS — `php -l app/Http/Controllers/Kasir/KasirController.php` setelah penambahan `fontSizeNota` continuous.
- NOT TESTED — hasil cetak fisik di printer dot-matrix. CSS sudah mengirim ukuran dan orientasi, tetapi driver printer kasir perlu diverifikasi ulang; bila driver memaksa Portrait, orientasi tetap harus diganti di dialog cetak.

## Keselamatan

- File produksi, `.env`, `oriondb`, kredensial, sertifikat, backup: TIDAK DISENTUH.
- Merge/deploy: TIDAK DILAKUKAN.
- Perubahan hanya pada view, controller, model, dan migration.
