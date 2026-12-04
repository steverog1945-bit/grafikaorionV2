# Bukti Penyelesaian SPK (thermal) — bukti fisik pekerjaan produksi

Tanggal: 4 Desember 2026 · Branch: `feat/fls280-finishing-v2`
Diuji live di staging terisolasi `http://127.0.0.1:8899` (DB sintetis
`percetakan_erp_finishing_testing`, bukan DB produksi).

## 1. Masalah

SPK adalah **instruksi kerja**: dicetak sebelum item dikerjakan, dan itu
normal. Yang belum ada adalah **dokumen bukti bahwa produksi sudah
menyelesaikan item**. Tanpa dokumen itu, serah-terima ke QC/collecting hanya
lisan, dan arsip produksi tidak punya bukti fisik.

## 2. Yang ditambahkan

Dokumen baru **Bukti Penyelesaian SPK** (thermal, A4 opsional):

- Rute: `GET /produksi/{id}/bukti-selesai/{format?}` →
  `produksi.bukti-selesai` (`format` = `thermal` default, `a4`).
- Controller: `ProduksiController::buktiSelesai()`.
- View: `resources/views/produksi/bukti-selesai.blade.php`.
- Tombol di halaman Produksi: ikon struk hijau (**Cetak Bukti Penyelesaian
  SPK (Thermal)**) muncul **hanya** pada baris dengan `status_spk = Selesai`,
  di samping tombol cetak SPK per item yang sudah ada.
- Pesan sukses "Tandai Selesai" sekarang mengarahkan ke filter
  **Status Produksi = Selesai**, tempat tombol bukti berada.

Isi dokumen:

| Bagian | Isi |
|---|---|
| Stempel | **SELESAI** (kotak garis tebal) |
| Identitas | No. SPK, No. Nota, waktu selesai, operator penyelesai, konsumen, divisi/mesin |
| Pekerjaan | Nama file, produk, luas hitung (bila metode ukuran), qty order / qty cetak |
| Bahan | Pemakaian bahan tercatat per item (finishing + BOM), digabung per bahan, qty + satuan |
| QC | Hasil inspeksi terakhir (lolos/reject) atau "Belum diperiksa" |
| Status | Status SPK: SELESAI |
| Kaki | Waktu & user pencetak, catatan "bukan nota atau surat jalan", dua kolom paraf (Produksi / QC-Collecting) |

## 3. Batas keamanan yang dikunci

- Hanya SPK berstatus **Selesai** yang bisa dicetak. Item `Antre/Desain/Cetak/
  Pending/Batal` → **403**. Tidak ada "bukti selesai" untuk pekerjaan yang
  belum selesai.
- Order harus masih aktif (`status_nota = Aktif`,
  `status_order = Diterima Kasir`). Order yang dibatalkan → 403.
- Operator yang dibatasi divisi tetap terkena filter `DivisiService`; item
  divisi lain → 403. Item tidak ada → 404.
- Dokumen **tidak mengubah** status, stok, HPP, atau jurnal. Hanya membaca.
- Waktu & operator penyelesaian diambil dari `audit_logs` transisi Selesai
  (`"SPK item #ID diselesaikan"`). Bila log lama tidak ada, dipakai
  `updated_at` dengan operator "-", supaya dokumen lama tetap bisa dicetak.

## 4. Uji

| Tes | Hasil |
|---|---|
| `BuktiSelesaiSpkTest` | **OK — 3 tes / 14 assertion** (isi dokumen, 403 untuk belum selesai, 404 untuk item tidak ada) |
| `ProduksiCekTest` | OK — 3 tes / 60 assertion |
| `DesainHanyaLihatProduksiTest` | OK — 3 tes / 23 assertion |
| `KetProduksiRingkasTest` | OK — 4 tes / 6 assertion |
| `PrintNotaThermalTest` | OK — 8 tes / 32 assertion |
| `SpkCetakMultiItemTest` | OK — 1 tes / 12 assertion |

`php -l` controller & route bersih; `php artisan view:cache` berhasil;
`git diff --check` bersih.

## 5. Bukti visual (staging, data sintetis)

Item uji: SPK #30, nota `UJI-20261203-003`, konsumen "Konsumen Uji FLS280".
Item ditandai **Selesai lewat UI Produksi** (bukan update DB langsung), lalu
dokumen dibuka dari tombol barunya.

- `docs/reviews/assets/spk-bukti-selesai/01-produksi-tombol-bukti.png` —
  baris Selesai di halaman Produksi dengan tombol bukti (ikon struk hijau).
- `docs/reviews/assets/spk-bukti-selesai/02-thermal-bukti.png` — dokumen
  Bukti Penyelesaian SPK thermal (420 px, setara kertas 80 mm).
- `docs/reviews/assets/spk-bukti-selesai/03-aksi-tombol-crop.png` — crop
  kolom Aksi: detail, cetak SPK, cetak bukti penyelesaian.

## 6. Belum termasuk (langkah berikutnya)

- **Log cetak / salinan ke-N**: dokumen saat ini hanya mencatat waktu & user
  pencetak, belum menghitung jumlah reprint. Log reprint butuh tabel/kolom
  baru dan belum dikerjakan.
- Nomor dokumen khusus bukti (mis. `BPS/2026/0001`) belum ada; identitas
  memakai No. SPK + No. Nota.
- Bukti ini **bukan** surat jalan. Serah-terima ke pelanggan tetap memakai
  dokumen Collecting.
