# V2 — Cetak SPK nota multi-item: satu aksi di kolom Aksi + grup visual baris

Tanggal: 4 Desember 2026 · Branch: `feat/fls280-finishing-v2`
Port dari staging `d78f7c75` (lolos uji live browser di
`127.0.0.1:8899`, DB sintetis `percetakan_erp_finishing_testing`).

## 1. Masalah

Halaman SPK menampilkan aksi cetak ganda untuk satu nota multi-item:

- tautan kecil **"daftar SPK"** di bawah nama file, diulang di setiap baris;
- tombol **Cetak SPK (Thermal)** per item di kolom Aksi.

Nota 3 item berarti 3 tautan + 3 tombol cetak. Aksi cetak menumpuk dan
penempatannya di bawah nama file sulit ditemukan.

## 2. Perubahan

`resources/views/spk/index.blade.php`:

- Tautan "daftar SPK" di bawah nama file dihapus.
- Nota multi-item menjadi satu blok order: tiap baris diberi kelas
  `spk-nota-row` + `spk-nota-start` / `spk-nota-mid` / `spk-nota-end`
  berdasarkan jumlah baris nota yang tampil di halaman itu
  (`countBy('id_transaksi')`).
- Tepat **satu** tombol **"Cetak N item"** di kolom Aksi baris pertama grup,
  menuju rute lama `spk.print-nota` (thermal). Tidak ada rute, controller,
  query, atau data baru.
- Tombol cetak per item disembunyikan hanya untuk baris yang masuk grup
  nota multi-item.
- Nota satu item tidak berubah: tetap tombol cetak per item.

`resources/css/mobile-spk.css`:

- Aturan `.spk-order-print` mobile: 44px, padding sentuh, jarak dari aksi item.
- Blok `@media screen and (min-width: 768px)` (desktop saja): latar grup,
  garis atas/bawah, rel kiri, tanpa pemisah internal, chip cetak ringkas.
  Baris urgent tetap memakai latar pink. Aturan mobile tidak berubah.

`tests/Feature/SpkCetakMultiItemTest.php` mengunci perilaku:

- nota 3 item: `spk.print-nota` tepat 1x, "Cetak 3 item" 1x, kelas
  start/mid/end masing-masing 1x;
- tidak ada `spk.print` per item untuk nota multi-item;
- nota 1 item: tanpa kelas grup, tetap punya cetak per item, tanpa tautan
  nota.

### Mengapa bukan `rowspan`

Di viewport <768px setiap baris tabel menjadi kartu. `rowspan` membuat kartu
item ke-2/ke-3 kehilangan checkbox dan tombol aksinya. Karena itu yang
disatukan adalah tampilan + aksi cetak nota, sedangkan checkbox, status, dan
aksi per item tetap milik barisnya. Ini juga mencegah salah tekan ketika
beberapa item punya status/mesin berbeda.

## 3. Bukti

- Kode V2 identik dengan staging yang diuji live (diff kedua file = 0).
- Uji otomatis di V2 (DB uji terisolasi port 3307):

| Tes | Hasil |
|---|---|
| `SpkCetakMultiItemTest` | OK — 1 tes / 12 assertion |
| `SpkFilterTanggalTest` | OK — 14 tes / 34 assertion |
| `SpkLengkapTest` | OK — 5 tes / 27 assertion |
| `PrintNotaThermalTest` | OK — 8 tes / 32 assertion |

- `php artisan view:cache` berhasil; `npm run build` berhasil;
  `git diff --check` bersih.
- Screenshot diambil dari staging terisolasi (V2 tidak dijalankan ke DB
  produksi): `docs/reviews/assets/spk-cetak-multi/01-desktop-multi.png`,
  `02-mobile-multi.png`, `03-desktop-single.png`,
  `04-desktop-group-crop.png`, `05-desktop-group-dark.png`.

## 4. Ribuan cetak: boleh cetak sebelum selesai?

Boleh dan normal. SPK adalah instruksi kerja, bukan bukti selesai. Cetak
dilakukan justru saat pekerjaan akan dimulai. Yang perlu dijaga:

1. cap waktu cetak + nama user + "salinan ke-N";
2. reprint tercatat;
3. SPK tidak dipakai sebagai bukti barang selesai/kirim;
4. mencetak tidak mengubah status.

## 5. Alur nota & SPK yang disarankan

Alur sekarang (nota dulu, lalu SPK per item) **tidak keliru** dan sesuai
praktik percetakan. Yang belum ada adalah dokumen bukti penyelesaian di sisi
produksi. Alur lengkap yang disarankan:

1. **Nota** diterbitkan Kasir saat order disepakati — dokumen komersial
   (pelanggan, item, harga, pembayaran). Boleh dicetak ulang kapan saja.
2. **SPK per item** diturunkan dari nota dan dicetak saat pekerjaan diambil
   operator (lembar kerja di mesin). Satu item = satu SPK karena tiap item
   bisa beda mesin/divisi/status.
3. **Produksi** mencatat tahap dan bahan aktual. Saat pekerjaan selesai,
   produksi mencetak **Bukti Penyelesaian SPK** (thermal): nomor SPK + nota,
   item, qty order vs qty cetak, bahan terpakai, operator, waktu mulai/selesai,
   status QC, dan kolom paraf serah-terima.
4. **QC** memeriksa; bila lolos, item masuk **Collecting** dan dicetak tanda
   terima/surat jalan.
5. **Pembayaran** diselesaikan Kasir; nota menjadi bukti transaksi.

Langkah 3 adalah "next step" yang Bapak maksud: bukti fisik bahwa tim produksi
sudah menyelesaikan SPK. Itu memerlukan view/route cetak baru (dan pembacaan
pemakaian bahan aktual), jadi dikerjakan terpisah setelah perubahan ini.
