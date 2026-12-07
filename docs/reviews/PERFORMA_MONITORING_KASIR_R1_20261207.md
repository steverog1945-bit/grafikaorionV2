# R1 - Paginasi Dua Langkah Monitoring Kasir (7 Desember 2026)

Status: diterapkan. Melengkapi `docs/reviews/PERFORMA_MONITORING_KASIR_20261207.md`.

## Masalah

`/kasir/monitoring` menjalankan satu query besar:

- `LEFT JOIN (SELECT id_transaksi, SUM(nominal) ... GROUP BY id_transaksi)`
- `JOIN konsumen`, `JOIN users`
- `ORDER BY COALESCE(transaksi.updated_at, transaksi.tgl_order) DESC`
- `paginate(20)`

Pada 1 juta nota (MariaDB 10.4.32, DB sintetis) hasil ukurnya: query baris 18-20 detik + query hitung 12-14 detik = **30-34 detik per halaman**. `EXPLAIN` menunjukkan perencana mulai dari `users` -> `konsumen` (BNL 99 ribu baris) -> `transaksi` lewat FK `id_konsumen`, lalu `Using temporary; Using filesort` atas seluruh tabel. Indeks `transaksi_updated_at_index` tidak terpakai karena `COALESCE(...)` bukan ekspresi terindeks.

## Perubahan

### `app/Http/Controllers/Kasir/KasirController.php` - `index()`

Query dipecah menjadi tiga langkah, dengan syarat WHERE yang sama (satu closure `$terapkanFilter`):

1. **Hitung total** - tetap memakai `JOIN konsumen` + `JOIN users` seperti sebelumnya. Pada data 1 juta baris, kehadiran kedua join membuat perencana memilih rencana 12-14 detik; tanpa join justru 143 detik untuk data yang sama, jadi join sengaja dipertahankan meski kolomnya tidak dipakai menghitung.
2. **Ambil 20 id halaman** - tanpa join tampilan, hanya `transaksi` + agregat pembayaran (untuk filter status), `ORDER BY transaksi.updated_at DESC, transaksi.id_transaksi DESC`, `LIMIT 20`. Terukur **0,02-0,05 detik** karena memakai indeks `updated_at`.
3. **Ambil kolom tampilan untuk 20 id itu** - join `konsumen`/`users`/agregat hanya untuk 20 baris, diurutkan ulang dengan `FIELD(id_transaksi, ...)` supaya urutan langkah 2 dipertahankan.

Hasil dirangkai menjadi `LengthAwarePaginator` (total, 20 per halaman, `query` = query string saat ini) sehingga komponen `x-table.pagination` tetap bekerja tanpa perubahan view.

### `database/migrations/2026_12_07_120000_backfill_transaksi_updated_at.php`

`ORDER BY updated_at` hanya setara dengan rumus lama `COALESCE(updated_at, tgl_order)` bila tidak ada `updated_at` NULL. Migrasi mengisi `updated_at = tgl_order` untuk baris lama yang NULL (satu kali, hanya baris yang NULL).

Seluruh jalur insert transaksi yang ada sudah mengisi `updated_at`
(`PenjualanCheckoutService`, `PenjualanBarangController`, `QuotationController`), jadi baris baru tidak akan NULL.

### Catatan kesetaraan urutan

- Tambahan `id_transaksi DESC` sebagai kunci kedua hanya memutus seri ketika `updated_at` sama persis; tanpa itu urutan antar-baris bisa berubah antar halaman.
- Baris dengan `updated_at` NULL yang muncul **setelah** migrasi dijalankan (mis. insert manual di luar aplikasi) akan diurutkan paling bawah, bukan menurut `tgl_order`. Ini konsekuensi yang disadari dan dijaga oleh migrasi + jalur insert yang ada.

## Bukti

### Tes kesetaraan (`tests/Feature/KasirMonitoringPerformaTest.php`, 6 tes / 19 assertion)

| Tes | Isi |
|---|---|
| halaman pertama sama dengan urutan rumus lama | 26 nota dengan `updated_at` dibalik dari `tgl_order`; 20 id pertama harus identik dengan `ORDER BY COALESCE(updated_at, tgl_order) DESC` |
| halaman kedua sama dengan slice rumus lama | `?page=2` sama dengan `LIMIT 20 OFFSET 20` rumus lama |
| total paginasi sama | `total()` = jumlah baris yang cocok |
| filter status tetap benar | filter `Lunas` hanya memunculkan nota lunas; default menyembunyikannya |
| penjaga performa | query pengambil id tidak boleh punya `join konsumen`/`join users` dan tidak boleh `ORDER BY COALESCE` |
| migrasi backfill | baris `updated_at` NULL terisi `tgl_order` |

### Regresi

- 74 tes Kasir/pembayaran/lifecycle: **lulus, 337 assertion**.
- Full suite staging: lihat `audit-fix-full-3.log`.

### Waktu (1 juta nota, MariaDB 10.4.32, port 3307)

| Bagian | Sebelum | Sesudah |
|---|---|---|
| Query baris halaman | 18-20 s | **0,03-0,05 s** |
| Query hitung paginasi | 12-14 s | 12-14 s (belum diubah) |
| **Total per halaman** | **30-34 s** | **12-14 s** |

## Yang masih menjadi bottleneck

Biaya yang tersisa seluruhnya ada di `COUNT(*)` untuk nomor halaman. Hitungan itu harus memeriksa 1 juta nota karena status "Belum Bayar/DP" adalah perbandingan dua kolom (`total_terbayar` vs `total_bayar`) yang tidak bisa diindeks.

Pilihan lanjutan (butuh keputusan owner):

1. **Kolom status materialisasi + indeks** `(status_order, status_materialisasi, status_nota)` -> hitungan mendekati instan. Perlu kolom baru, backfill, dan penjagaan konsistensi setiap pembayaran.
2. **Tanpa total** (`simplePaginate`: hanya tombol sebelumnya/berikutnya) -> menghapus 12-14 detik sekaligus, tetapi komponen paginasi kehilangan nomor halaman dan teks "dari N data".
3. **Cache total 30-60 detik** -> halaman biasa 0,05 detik, tetapi jumlah halaman bisa tertinggal maksimal satu menit.

## Keterbatasan

- Angka dari data sintetis; distribusi produksi (termasuk baris lama `updated_at` NULL) belum diukur.
- Beban paralel/multi-user, cache dingin, dan rencana eksekusi MySQL 8 **NOT TESTED**.
- Verifikasi UI tetap render HTML server + tes otomatis, bukan tangkapan layar browser.
