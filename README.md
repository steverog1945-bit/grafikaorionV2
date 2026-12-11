# Orion Grafika ERP

Sistem manajemen percetakan Orion Grafika. Satu aplikasi web untuk menangani
pesanan masuk, produksi, kasir, stok bahan, dan pembukuan keuangan, dengan
tampilan desktop dan PWA untuk perangkat mobile.

## Modul

Menu dan route mengikuti folder view di `resources/views/`:

- **Kasir** (`kasir/`): transaksi penjualan, monitoring transaksi, kelola kas.
- **Penjualan** (`penjualan/`, `quotation/`, `berkas-order/`, `konsumen/`):
  order, penawaran, berkas order, data konsumen dan deposit.
- **Produksi** (`produksi/`, `spk/`, `monitoring_cetak/`, `qc/`, `finishing/`,
  `jasa-jahit/`): SPK, monitoring cetak, QC, finishing, jahit.
- **Gudang dan stok** (`pembelian-bahan/`, `kedatangan-bahan/`, `kartu_stok/`,
  `stock-opname/`, `waste/`): pembelian bahan, kedatangan, kartu stok, opname,
  waste.
- **Collecting dan Jersey** (`collecting/`, `jersey/`).
- **Keuangan** (`akuntansi/`, `kas-kecil/`, `accounting-period/`,
  `pengaturan/`): jurnal, kas kecil, periode akuntansi, tarif listrik.
- **Lainnya**: laporan, master data, akses pengguna, audit log, backup, dan
  pengaturan aplikasi.

## Teknologi

| Bagian | Dipakai |
| --- | --- |
| Bahasa | PHP ^8.2 |
| Framework | Laravel 12 |
| Database | MySQL/MariaDB |
| Tampilan | Blade, Bootstrap 5, Tailwind CSS 4 |
| Aset | Vite 7 |
| Tes | PHPUnit 11 (suite `Unit` dan `Feature`) |

## Menjalankan di lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate
php artisan serve
```

Atur koneksi database di `.env` sebelum `migrate`. `.env.example` memakai
SQLite; untuk MySQL/MariaDB isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
`DB_USERNAME`, dan `DB_PASSWORD` sesuai server lokal.

## Tes

```bash
php artisan test
```

Suite Feature butuh database MySQL yang terpisah dari data kerja. Isi variabel
`DB_*` ke database uji kosong sebelum menjalankan tes; jangan arahkan tes ke
database produksi atau database kantor.

## Dokumentasi

Semua dokumen proyek ada di `docs/`. Indeksnya di `docs/README.md`, laporan
audit dan review bertanggal di `docs/reviews/`, arsip di `docs/arsip/`. Root
repo hanya menyimpan `README.md`, `AGENTS.md`, dan `CLAUDE.md`.

## Alur kerja

Perubahan dikerjakan di branch fitur, lalu di-PR ke `main`. `main` adalah
branch default repo. Jangan push langsung ke `main`.
