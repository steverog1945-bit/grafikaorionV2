# Biaya Desain Jersey & Pemakaian Sublime dari Monitoring Cetak

Tanggal: 15 Desember 2026
Branch kerja: `audit/staging-2026-12-12` (worktree staging terisolasi) → fast-forward ke `grafikaorionV2`
Ruang lingkup: UI + validasi + layanan baca data. Tidak ada perubahan pada alur bisnis kasir, stok otomatis, atau RBAC.

## 1. Biaya desain order jersey (dipisah dari Biaya Tambahan)

### Masalah
Sebelumnya biaya jasa desain dicampur ke kolom `additional_charge`, sehingga laporan tidak bisa memisahkan pendapatan desain dari biaya lain (ongkir, dll.) dan tidak ada penjagaan bahwa order memang perlu desain.

### Perubahan
- Migrasi `database/migrations/2026_12_15_010000_add_biaya_desain_to_jersey_orders.php`: kolom `biaya_desain` DECIMAL(12,2) DEFAULT 0 setelah `additional_charge`. Idempoten (`Schema::hasColumn`) dan additive - order lama bernilai 0 sehingga totalnya tidak berubah.
- `App\Models\JerseyOrder`: `biaya_desain` masuk `$fillable`, cast `decimal:2`, dan `recalculateTotal()` menjadi
  `total = subtotal baris - diskon + biaya tambahan + biaya desain`.
- `JerseyOrderController`:
  - `store`/`update` memvalidasi `biaya_desain` (`nullable|numeric|min:0`) dan menormalkan format rupiah id-ID ("50.000" menjadi 50000).
  - Penjaga server `validasiBiayaDesain()`: nilai > 0 **ditolak** bila Status Desain bukan "Perlu desain" atau Operator Desain belum dipilih. Penjaga memakai desainer efektif hasil `DesainKomisiService::kunciDesainer()` (role Operator Desain tetap terkunci ke dirinya).
  - `update` hanya menerapkan penjaga bila field benar-benar dikirim; form yang tidak memuat kolom ini (mis. simpan status saja) tidak menghapus biaya yang sudah tercatat.
  - Role tanpa hak harga tidak bisa mengisi/mengubahnya (di-unset seperti diskon & biaya tambahan).
  - `previewHarga()` ikut menghitung biaya desain di `total_order` agar ringkasan live sama dengan angka yang disimpan.
- UI:
  - `jersey/orders/create.blade.php`: field "Biaya Desain (Rp)" di samping Biaya Tambahan; hanya tampil dan aktif saat status "Perlu desain" dan desainer sudah dipilih (listener `change` pada pilihan desainer + tombol status). Input dinonaktifkan (disabled) saat tidak memenuhi guard sehingga tidak ikut terkirim.
  - `jersey/orders/show.blade.php`: field edit dengan guard yang sama (termasuk saat desainer terkunci otomatis), plus baris "Biaya Desain (nama desainer)" pada ringkasan order.
  - `jersey/orders/print.blade.php`: baris Biaya Desain pada cetak ringkasan bila > 0.
  - Perubahan input biaya desain memicu preview harga ulang (debounce 400 ms yang sudah ada).

## 2. Pemakaian Sublime Paper & Tinta Sublime dari Monitoring Cetak

### Masalah
Panel pemakaian Sublime hanya menerima input manual; angka tidak diambil dari data mesin cetak yang sudah direkam agent. Nama berkas cetak juga sering memuat ukuran, tetapi belum dimanfaatkan.

### Perubahan
- `App\Services\SublimeMonitoringService` (baru):
  - Menemukan mesin monitoring Sublime: `config('monitoring_cetak.sublime_mesin_id')` → nama `%F7270%`/`%SUBLIME%` → mesin ERP bertipe Sublime.
  - `luasDariNama()` membaca pasangan ukuran `W x H` dari `doc_name`, dengan satuan eksplisit (mm/cm/m) atau heuristik (>=400 = mm, <=10 = m, selebihnya cm). Nilai di luar 0,01-500 m2 per job diabaikan (kemungkinan bukan ukuran cetak).
  - `ringkasan(dari, sampai)`: menghitung event `completed` pada jendela waktu, luas total, jumlah job tanpa ukuran terbaca, roll Sublime Paper (`luas / nilai_konversi`), dan tinta per warna (`luas x pemakaian_tinta ml/m2 / konversi satuan`).
  - `untukOrder()`: jendela produksi order = audit log pertama yang mengubah status menjadi `proses` (fallback `created_at`), menyaring job yang nama berkasnya memuat nama konsumen/tim/nomor order (token >= 4 huruf). Bila tidak ada job yang cocok, panel menampilkan **total seluruh mesin** pada periode itu dan menandainya jelas bukan alokasi order.
- `GET /jersey/{order}/sublime-monitoring` (throttle `polling`) + `JerseyOrderController::sublimeMonitoring()` mengembalikan JSON `Cache-Control: no-store`; halaman detail juga merender data awal langsung dari server.
- Panel di `jersey/orders/show.blade.php`: kartu Monitoring Cetak (job, luas, tanpa ukuran, rincian kertas/tinta), tombol "Segarkan" dan "Isi dari Monitoring", auto-refresh 15 detik saat tab terlihat.
  - "Isi dari Monitoring" **tidak** memotong stok. Tombol menyalin luas/qty ke form pemakaian setelah konfirmasi, mengisi `sumber=monitoring-cetak` dan catatan; untuk tinta diisi qty liter hasil hitung. Bila nama order tidak ditemukan di nama berkas, dialog memberi peringatan bahwa angka = total mesin.
- Kartu "Pemakaian Sublime Hari Ini" di `monitoring_cetak/index.blade.php`, disertakan pada payload polling 4 detik (`MonitoringCetakController::payload()`).
- Config baru `monitoring_cetak.sublime_mesin_id` (opsional; deteksi otomatis bila kosong).

### Batasan yang disengaja
`monitoring_events` tidak menyimpan relasi ke order. Karena satu mesin bisa mencetak beberapa order pada periode yang sama, angka monitoring adalah **usulan**; pemotongan stok tetap lewat form pemakaian yang dikonfirmasi operator (mekanisme `JerseySublimeStokService` yang sudah ada).

## 3. Karakter rusak (U+FFFD / mojibake)

Diperbaiki 3 lokasi source yang terbukti mengandung karakter rusak:
- `resources/views/laporan/produksi.blade.php`: header `mÂ²` diganti `m²`.
- `resources/views/layouts/app.blade.php` (2 baris fallback logo): `-` + U+FFFD diganti emoji printer (sesuai commit asal `1486a328`).
- `resources/css/mobile-operations.css`: komentar `DARK MODE` + U+FFFD diganti tanda pisah.

`tools/cek-pengodean.php` dan `tools/perbaiki-pengodean.php` sengaja memuat contoh pola mojibake sebagai data deteksi - tidak diubah. Scan ulang kini hanya menemukan 2 berkas alat tersebut.

Catatan: karakter "tidak terbaca" pada `/monitoring-cetak` yang dilaporkan bukan data rusak - seluruh `doc_name` ASCII; simbol `≈`/`–` hanya tampil rusak di konsol PowerShell. Di UI web tampil normal.

## 4. Validasi

| Uji | Hasil |
| --- | --- |
| `tests/Feature/JerseyBiayaDesainTest.php` (baru, 7 tes) | PASS - total menyertakan biaya desain, ditolak saat siap cetak, ditolak tanpa desainer, update menyimpan & menolak, preview harga, halaman detail |
| `tests/Feature/SublimeMonitoringTest.php` (baru, 7 tes) | PASS - parser ukuran mm/cm/m/desimal, agregasi job & tinta & kertas, periode kosong, filter nama order + pembanding mesin, JSON endpoint + header no-store, panel di halaman detail |
| Suite Jersey & Monitoring (13 berkas, 102 tes) | PASS |
| Full PHPUnit | PASS - 1848 tes / 8191 assertion / 0 gagal / 109 skipped (MySQL 127.0.0.1:3307, DB `percetakan_erp_v2maint_testing`) |
| PHPStan (4 berkas diubah) | `[OK] No errors` |
| `php artisan view:cache` | Blade terkompilasi tanpa galat |
| `git diff --check` | bersih |

Perbaikan pendukung: `tests/Feature/LandingPageBuilderMigrationTest.php` tidak lagi mengunci nama schema `percetakan_erp_testing` (memakai `DB::connection()->getDatabaseName()`), sehingga suite bisa dijalankan pada DB uji terisolasi mana pun.

## 5. Catatan operasional
- Sebelum fitur dipakai, jalankan `php artisan migrate --force` pada environment tujuan agar kolom `biaya_desain` ada. Tanpa kolom itu, halaman order jersey akan gagal menyimpan (bukan gagal diam-diam).
- `MONITORING_CETAK_SUBLIME_MESIN_ID` opsional. Bila dikosongkan, mesin dideteksi dari nama F7270/SUBLIME.
- Tidak ada merge ke `main`, tidak ada deploy, tidak ada akses ke produksi `C:\xampp\htdocs\grafikaorion`, `.env`, atau `oriondb`.
