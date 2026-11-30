# Audit & Perbaikan: Input Pesanan, SPK Jersey, Urutan Ukuran, Import/Export CSV

Branch: `feat/jersey-spk-size-csv` (dari `origin/main` `2a8ae4499854f2db08ab13e26fe8744ac7946481`)
Tanggal audit: 30 November 2026
Lingkungan uji: MariaDB 10.4.32 **terisolasi** pada `127.0.0.1:3307`, datadir
`C:\Users\User\AppData\Local\Temp\opencode\mariadb3307`, skema
`percetakan_erp_testing` (dibuat kosong untuk `RefreshDatabase`). Server asli
port 3306, `.env`, `oriondb`, data produksi, sertifikat, dan backup **tidak
disentuh**.

## Temuan audit (faktual, dari source `origin/main`)

| # | Temuan | Bukti | Dampak | Status |
|---|---|---|---|---|
| 1 | `JerseyOrderController::store()`, `updateLines()`, `storeLineSusulan()` memanggil `$this->validasiSleeveCollar($request)`, tetapi metode itu **tidak ada** | Commit `a37e8169` menambah 3 pemanggilan tanpa mendefinisikan metode; probe HTTP menghasilkan `Error: Call to undefined method ...` (HTTP 500) | **Seluruh simpan order jersey gagal**, termasuk input baru, edit barang, dan susulan | DIPERBAIKI |
| 2 | `<script>` utama halaman `create.blade.php` rusak: `forEach(el => { ... })` untuk `.wrapper-lengan-kerah-default` kehilangan `});` | `node --check` pada blok script yang terekstrak: `SyntaxError: missing ) after argument list` di baris penutup fungsi `perbaruiVisibilitasLenganKerah` | Browser menolak **seluruh blok JS** halaman input jersey baru: tambah barang/pemain, preview harga, upload thumbnail, CSV, semuanya mati | DIPERBAIKI |
| 3 | `show.blade.php` dan `spk-print.blade.php` mengurutkan pemain dengan `sortBy([['sort_size_order', 'asc'], ...])`, tetapi atribut/accessor `sort_size_order` tidak pernah didefinisikan | `grep` seluruh `app/` + `resources/views/`: hanya 2 pemakaian, nol definisi | Kolom urutan bernilai `null`, jadi daftar pemain hanya terurut nama / urutan input, bukan ukuran | DIPERBAIKI |
| 4 | `tambahBarisPemain()` memakai `querySelectorAll('.baris-pemain').length` sebagai indeks `name="...[items][N]..."` di 3 halaman | `create.blade.php:305`, `edit-lines.blade.php:194`, `show.blade.php:577` (sebelum perbaikan) | Setelah satu baris dihapus, indeks baru bertabrakan dengan indeks yang masih ada → input `name` ganda, pemain bisa hilang saat disimpan | DIPERBAIKI |
| 5 | CSV hanya punya Import + Template; tidak ada Export dari data yang sedang diisi | `_csv-pemain-card-buttons.blade.php` berisi 2 tombol | Tidak ada jalur untuk memindahkan/cadangkan daftar pemain yang sudah diketik ke spreadsheet lain | DITAMBAHKAN |
| 6 | Input pesanan umum (Penjualan) | Pemeriksaan statis script `resources/views/penjualan/*.blade.php` dan `PenjualanController::create/store` | Tidak ditemukan bug baru yang terbukti dalam ruang lingkup audit ini | TIDAK ADA PERUBAHAN |

## Perbaikan yang diterapkan

1. **`app/Http/Controllers/Jersey/JerseyOrderController.php`**
   - Menambahkan `validasiSleeveCollar(Request $request)` yang menggantikan rule
     `required` yang dilepas di `a37e8169`: Lengan/Kerah wajib hanya untuk tipe
     produk dengan `has_sleeve_collar = 1`; mode Daftar Pemain memakai pilihan
     per pemain; tipe tanpa lengan-kerah tetap nullable. Error memakai
     `ValidationException::withMessages()` dengan kunci baris yang benar.
   - `editLines()` eager-load `lines.items.jerseySize` agar urutan memakai
     `sort_order` master tanpa N+1 query.

2. **`app/Models/JerseyOrderItem.php`**
   - Accessor `sort_size_order`: `sort_order` Master Ukuran bila relasi
     tersedia; fallback peta urutan nama (`XS, S, M, L, XL, 2XL, ...`) untuk
     data lama tanpa `jersey_size_id`.

3. **Tampilan & urutan**
   - `spk-print.blade.php`, `show.blade.php`, `_line-card-fields.blade.php`
     kini benar-benar mengurutkan pemain menurut master ukuran, lalu nama.
   - Tombol **Urut Ukuran** di setiap kartu; urutan option dropdown adalah
     urutan master, sehingga tidak ada daftar ukuran hard-code di JS.
   - Import CSV otomatis mengurutkan hasilnya sebelum ditampilkan.

4. **CSV**
   - Tombol **Export CSV** mengunduh pemain yang sedang ada di satu kartu
     (header tetap `nama;nomor;ukuran;gender;lengan;kerah`, BOM UTF-8, CRLF,
     escaping `;`/`"`/newline, nama berkas dari nama barang).
   - Toolbar 4 tombol (Urut Ukuran / Template / Export / Import) memakai
     gaya konsisten; panel hasil kini punya status sukses, error, dan peringatan
     serta membersihkan kelas lama.
   - Parser/validasi import yang sudah ada tidak diubah: tetap atomik dan
     memvalidasi ukuran/lengan/kerah terhadap master.

5. **JS & indeks baris**
   - Penutup `});` yang hilang di `create.blade.php` dikembalikan.
   - `tambahBarisPemain()` di create/edit/show memakai indeks maksimum + 1.

## Validasi

| Pemeriksaan | Hasil |
|---|---|
| Probe HTTP store sebelum perbaikan | FAIL → `Call to undefined method ...validasiSleeveCollar()` (HTTP 500) |
| `JerseyOrderHttpTest` sesudah perbaikan | **PASS 15/15**, 81 assertion (termasuk 5 test regresi baru) |
| Seluruh test dengan filter `Jersey` | **PASS 98/98**, 461 assertion |
| Suite lengkap | lihat "Hasil suite lengkap" di bawah |
| `php -l` controller, model, test | **PASS** |
| `git diff --check` | **PASS** (tanpa whitespace error) |
| `php artisan view:clear && view:cache` | **PASS** (semua Blade terkompilasi) |
| `node --check` pada blok script yang terekstrak | **PASS** untuk `_csv-pemain-tools`, `_urut-ekspor-pemain`, `edit-lines`, `show`; `create` PASS setelah perbaikan (sisa kesalahan ekstraksi murni karena ekspresi Blade `@json`/`route()` belum dirender) |
| Browser staging / screenshot ERP asli | **PASS** — ekstensi browser tersambung; Laravel dijalankan di `http://127.0.0.1:8123` dengan DB sintetis 3307. Login, halaman input, detail order, dan SPK dimuat HTTP 200 tanpa console error. |
| Pengujian interaksi CSV/Urut Ukuran di browser | **PASS** — tombol Urut Ukuran mengubah urutan M/L/S/XL/2XL menjadi S/M/L/XL/2XL; indeks baris setelah hapus + tambah menjadi `0,1,3,4,5` (tanpa duplikat); import CSV otomatis terurut S/M/XL; Export CSV menampilkan panel sukses `CSV diekspor: 5 pemain ...`. |
| Touch target toolbar (viewport 390×844) | **PASS** — Urut Ukuran / Template / Export / Import masing-masing tinggi 44px CSS. |

### Hasil suite lengkap

`FAIL` — 1471 test, 3249 assertion, **754 errors, 47 failures, 7 risky**, 230 deprecation.
Contoh akar error: `Unknown column 'status_nota' in 'field list'` (`AlurParalelTest.php:208`) dan
`Table 'percetakan_erp_testing.audit_logs' doesn't exist` (`AuditLogger.php:35`). Keduanya
adalah ketidaksesuaian skema/migrasi yang sudah ada di source dan tidak menyentuh file yang
diubah di task ini. Suite jersey terfokus tetap **PASS 98/98**, sehingga kegagalan suite
lengkap tidak dianggap sebagai regresi perbaikan ini, tetapi juga **tidak dinyatakan lulus**.

### Bukti visual staging (PNG asli, bukan gambar generasi)

Semua berkas di bawah diambil dari browser Laravel staging terisolasi di atas dan tersimpan
fisik di `docs/reviews/assets/jersey-input-spk-csv/`:

| Berkas | Konten |
|---|---|
| `01-create-card-desktop.png` | Form input jersey: toolbar Urut Ukuran / Template / Export / Import + daftar pemain hasil import |
| `02-create-card-mobile.png` | Kartu yang sama pada viewport 390×844 (CSS scale 2) |
| `03-detail-order-desktop.png` | Detail order: pemain tampil S, M, L, XL walaupun input awal M, L, S, XL |
| `04-spk-desktop.png` | SPK barang: urutan pemain S, M, L, XL |
| `05-detail-order-mobile.png` | Tabel pemain detail order pada viewport 390×844 |
| `06-spk-mobile.png` | SPK lengkap pada viewport 390×844 |

Data sintetis: user `audit_sintetis`, order `JO-STAGING-AUDIT-001`, 4 pemain dengan input
sengaja tidak terurut. Kredensial sintetis hanya dipakai di sesi browser staging dan tidak
disimpan di report. Tidak ada screenshot yang dikarang atau diambil dari produksi.

## Risiko & batas

- Perbaikan menyentuh validasi server: order jersey yang sebelumnya gagal 500
  kini dapat disimpan bila lengkap; tipe tanpa lengan-kerah tidak dipaksa
  mengisi field yang memang tidak ada.
- Pengurutan di form mengubah urutan DOM baris, bukan `name` field, jadi data
  yang dikirim tetap berpasangan dengan pemain yang benar.
- Export CSV berjalan di browser (client-side), tidak mengubah database.
- Tidak ada merge, deploy, force-push, atau push ke `main`.
