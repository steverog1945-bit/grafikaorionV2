# Benchmark Performa Monitoring Kasir - 7 Desember 2026

Status: pengukuran selesai, **belum ada perubahan kode**. Angka di bawah adalah hasil ukur langsung, bukan estimasi.

## Lingkungan

- DB sintetis `percetakan_erp_refute_perf_testing` di MariaDB **10.4.32**, `127.0.0.1:3307`. Bukan DB V2 (3306), bukan `oriondb`, bukan produksi.
- Volume: `transaksi` 1.108.998 baris, `transaksi_detail` 1.939.890, `pembayaran_riwayat` 664.482, `jurnal_umum` 993.959.
- Baris yang cocok filter halaman (`status_order='Diterima Kasir'` dan `status_nota<>'Dibatalkan'`): **1.000.000**. `updated_at` NULL: **0** (data sintetis).
- Diukur dengan `mysql` client + `Measure-Command`, tiap varian dijalankan dua kali (cache hangat). Angka detik.

## Hasil ukur

| Varian | Waktu |
|---|---|
| Halaman saat ini: derived `SUM(pembayaran_riwayat)` + join + `ORDER BY COALESCE(updated_at, tgl_order)` | **17,95 / 18,57 / 19,22 / 19,89** |
| Halaman, kolom mirror `total_terbayar`, plan sama | 18,47 / 21,46 |
| Count saat ini (tanpa join) | 2,95 |
| Count seperti dikirim Laravel (join `konsumen`+`users`, filter status turunan) | 15,28 |
| Count versi mirror, plan sama | 23,04 |
| `ORDER BY updated_at` (kolom sedikit) | **0,02 / 0,04** |
| `ORDER BY COALESCE(updated_at, tgl_order)` (kolom sedikit) | 3,02 / 3,21 |
| Dua langkah (id dulu) + `COALESCE` di ORDER BY | **62,89 / 84,63** |
| Dua langkah (id dulu) + `ORDER BY updated_at` | **0,02 / 0,05** |
| Halaman dioptimalkan (id dulu + status mirror + `ORDER BY updated_at`) | **0,03 / 0,04** |
| Count dioptimalkan (tanpa join, status mirror) | 3,79 / 5,20 |
| Count dengan subquery berkorelasi | 142,86 |

Konsistensi mirror: `ABS(transaksi.total_terbayar - SUM(pembayaran_riwayat)) > 0,005` = **0 baris** dari 1,1 juta (verifikasi 24,62 detik).

## Akar masalah

1. **`ORDER BY COALESCE(transaksi.updated_at, transaksi.tgl_order) DESC` tidak bisa memakai indeks.** `transaksi_updated_at_index` ada, tetapi ekspresi `COALESCE` membuatnya tidak terpakai sehingga MariaDB melakukan filesort atas 1 juta baris. Ini penyebab terbesar.
2. **Rencana eksekusi terbalik.** `EXPLAIN` menunjukkan optimizer mulai dari `users` → `konsumen` (BNL join, 99.318 baris) → `transaksi` lewat FK `id_konsumen`, lalu `Using temporary; Using filesort`. Indeks `updated_at` tidak dipakai sama sekali.
3. **Count ikut membawa join yang tidak dibutuhkan.** `paginate()` menghitung total baris dengan join `konsumen` + `users` yang tidak memengaruhi hasil hitung, sehingga count menjadi 15–23 detik, padahal tanpa join hanya 2,95 detik.
4. **Derived `SUM(pembayaran_riwayat)` bukan penyebab utama**, tetapi membuat setiap baris harus diagregasi bila dipakai untuk filter status.

## Rekomendasi (belum diterapkan)

**R1 - paginasi dua langkah (aman, dampak terbesar).** Ambil 20 `id_transaksi` lebih dulu memakai indeks, lalu join untuk tampilan. Semantik hasil identik. Perlu satu penyesuaian: agar `ORDER BY` tetap sargable, `updated_at` NULL diisi dari `tgl_order` (atau dibuat kolom persisten `urutan_kasir = COALESCE(updated_at, tgl_order)` + indeks). Tanpa salah satu langkah itu, urutan baris berubah untuk nota lama yang `updated_at`-nya NULL.
- Terukur: 18–20 detik → **0,03 detik** untuk halaman.
- Versi yang tetap memakai `COALESCE` di ORDER BY justru **lebih buruk** (63–85 detik), jadi bagian ini wajib disertai perubahan urutan.

**R2 - count tanpa join + hilangkan total saat data raksasa.** 15–23 detik → 3,8–5,2 detik. Bila nomor halaman tidak wajib, memakai tombol "berikutnya" menghapus sisa biaya ini hampir seluruhnya.

**R3 - keputusan: pakai kolom mirror `transaksi.total_terbayar` untuk filter status.** Derived table hilang dari jalur filter. Di data sintetis mirror **konsisten penuh** (0 selisih) karena dijaga `TerbayarSinkron`, tetapi tetap perlu backfill + pemeriksaan berkala sebelum dipakai di produksi.

**R4 - keputusan arsitektur.** Count 3,8–5,2 detik masih tersisa karena filter status dihitung dengan `CASE`, bukan kolom terindeks. Materialisasi `status_pembayaran` yang benar + indeks `(status_order, status_pembayaran, status_nota)` akan membuat count mendekati instan, tetapi menyentuh makna kolom yang sekarang dianggap salinan.

## Keterbatasan

- Seluruh angka berasal dari **data sintetis** dengan `updated_at` tanpa NULL. Distribusi nyata (nota lama `updated_at` NULL, `pembayaran_riwayat` tidak merata) **belum diuji**.
- Cache hangat; pembacaan pertama setelah restart bisa lebih lambat.
- Beban paralel/multi-user **NOT TESTED**.
- Rencana eksekusi MySQL 8 bisa berbeda dari MariaDB 10.4.

## Kesimpulan

Keluhan "30+ detik" dapat dijelaskan dan diukur ulang: **18–20 detik** pada 1 juta nota, dan biang keladinya adalah `ORDER BY COALESCE(...)` plus rencana eksekusi yang salah, **bukan** ukuran tabel semata. Perbaikan R1 + R2 menurunkan halaman ke **0,03 detik** dan total halaman menjadi sekitar 4–5 detik, tanpa mengubah hasil tampilan.
