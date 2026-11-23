# Analisa Margin Minus — PVC ID Card (ORG-20261110-017)

Tanggal: 23 November 2026
Sumber angka: operator (tampilan laporan Job Costing), bukan hasil query DB oleh agen.
Batasan: agen **tidak** mengakses `.env`, `oriondb`, server produksi, backup, atau kredensial. Tidak ada DB uji sintetis yang aktif. Semua angka di bawah adalah rekonstruksi dari source + angka yang diberikan operator.

---

## 1. Data yang diberikan operator

| Nota | Tanggal | Konsumen | Omzet | HPP | Rework | Waste | Biaya aktual | Laba | Margin |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|
| ORG-20261110-017 | 10 Nov 2026 | Arik | 144.000 | 591.570 | 0 | 0 | 591.570 | −447.570 | −310,8% |

Cek aritmetika laporan: `144.000 − 591.570 = −447.570`; `−447.570 / 144.000 = −310,8%`. Angka laporan konsisten, bukan bug penjumlahan.

## 2. Rekonstruksi HPP dari source

Konstanta yang terbaca di repo:

- Bahan `PVC`: `harga_rata_rata = 820.000` per **dus**, satuan hitung `pcs` (`docs/draft-input/bahan_baku_draft.csv:16,59`; `ImporDataRiilCommand` komit `90582831`).
- Asumsi impor: **1 dus = 100 kartu** → `nilai_konversi = 100` (catatan "ASUMSI isi ... PVC ID Card 100 pcs/dus").
- Toner KONICA: `0,00005 botol/lembar × 1.300.000 = 65`/pcs (`database/migrations/2026_09_24_210000_create_pemakaian_tinta_table.php`).
- Rumus BOM produk `PVC ID Card`: `Q` (1 pcs bahan per pcs jual).
- `PenjualanCheckoutService::pakaiBahanItem()` menghitung `qty_pakai / nilai_konversi × harga_rata_rata`, lalu menambah tinta; `LaporanController::hpp()` memakai `hpp_snapshot` apa adanya.

Rekonstruksi yang **pas sampai rupiah** dengan HPP nota:

```
qty = 18 pcs
nilai_konversi = 25          <-- nilai di DB, bukan 100
bahan PVC = 18 / 25 × 820.000 = 590.400
toner     = 18 × 65             =   1.170
HPP       = 590.400 + 1.170     = 591.570   (persis angka laporan)
```

Omzet `144.000 / 18 = 8.000`/pcs — di bawah harga dokumen (820.000/dus = 8.200/pcs) maupun hasil bagi dengan konversi 100.

## 3. Kesimpulan

1. **Bukan bug rumus/kode.** `BomCalculationService` dan `pakaiBahanItem()` sudah membagi `qty_pakai` dengan `nilai_konversi` dengan benar. Tidak ada alur kode yang menghasilkan 591.570 dari konversi yang benar.
2. **Akar masalah = konversi data master yang salah satuan.** Pemilik mengonfirmasi 23 Nov 2026: **1 dus berisi 25 lembar PVC + 50 pet file, 1 pet file menghasilkan 25 kartu**. Jadi `nilai_konversi` yang benar adalah `25 × 25 = 625 kartu/dus`. Nilai di DB = **25**, yaitu "kartu per lembar", tetapi dipakai seolah "kartu per dus" — HPP membengkak 25×.
   - Dengan konversi 625: HPP 18 kartu = `18/625 × 820.000 + 18 × 65 = 23.616 + 1.170 = 24.786` (turun dari 591.570).
   - HPP per kartu = `1.312 + 65 = 1.377`.
3. **Harga jual disetujui pemilik**: Rp **10.000/pcs dengan tier** (menggantikan ≈8.000 yang terpakai). Dengan konversi 625 dan tier usulan 10.000/9.500/9.000/8.500, margin per kartu ≈ +8.623 (+86%).
4. `ORG-20261109-054` tercatat terpisah di `docs/reviews/KOREKSI_KONVERSI_LANYARD_NCR.md` sebagai kasus konversi lanyard (`qty_pakai 25` roll → seharusnya `0,275`). Itu bukan PVC dan migrasi koreksinya belum dijalankan operator.

## 4. Yang sudah diubah agen (aman, UI saja)

- `resources/views/penjualan/create.blade.php`: thumbnail default yang gelap diganti tile `<x-thumb-berkas>` + lencana ekstensi; pratinjau gambar asli tidak diubah.
- `resources/views/laporan/hpp.blade.php`: angka margin negatif kini merah, bukan hijau (kartu ringkasan, ringkasan divisi, detail item). **Ini hanya keterbacaan, tidak mengubah angka margin.**

## 5. Perbaikan angka — migration disiapkan, belum dijalankan

File: `database/migrations/2026_11_23_100000_koreksi_konversi_dan_harga_pvc_id_card.php`

| Field | Nilai lama (terinferensi) | Nilai baru | Dasar |
|---|---:|---:|---|
| `bahan_baku.nilai_konversi` (kode PVC) | 25 | **625** | 25 lembar/dus × 25 kartu/lembar (konfirmasi pemilik) |
| `setting_harga.harga_jual` (PVC ID Card) | ≈ 8.000/pcs | **10.000 / 9.500 / 9.000 / 8.500** untuk min qty 1/10/50/100 | Persetujuan pemilik; tier bisa diedit operator sebelum eksekusi |

Migration bersifat **guarded** (`where nilai_konversi = 25`) dan menyimpan harga lama per `id_harga` ke tabel sementara `pvc_id_card_harga_lama_20261123` agar `down()` memulihkannya. Hanya dijalankan operator di **DB uji sintetis terisolasi** dengan GO; agen tidak menjalankan Artisan/migration dan tidak menyentuh DB produksi.

Efek yang diharapkan pada order 18 kartu: HPP **591.570 → 24.786**; omzet dengan harga baru 18 × 10.000 = 180.000; margin **+155.214 (+86,2%)**.

Data historis (`transaksi_detail_bahan_pakai`, `kartu_stok`, `hpp_snapshot`, jurnal) nota lama **sengaja tidak ditulis ulang**, konsisten dengan kebijakan di `KOREKSI_KONVERSI_LANYARD_NCR.md`. Angka −447.570 pada ORG-20261110-017 dengan demikian tetap tampil di laporan sampai ada keputusan terpisah untuk koreksi historis/jurnal.

## 6. Status validasi

- PASS: aritmetika laporan; rekonstruksi HPP cocok sampai rupiah; `git diff --check` bersih; kelas warna `rose`/`emerald` tersedia di CSS build; `php -l` migration.
- NOT TESTED: data live/DB uji, render halaman setelah perubahan, eksekusi migration dan angka sesudah koreksi data master.
- BLOCKED: akses DB produksi dilarang; tidak ada DB uji sintetis aktif (port 3307 tertutup); backup lokal terenkripsi; migrasi tidak dijalankan agen.
- Produksi: TIDAK DISENTUH. Merge/deploy: TIDAK DILAKUKAN.
