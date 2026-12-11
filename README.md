<p align="center">
  <img src="public/icons/icon-192.png" alt="Ikon Orion Grafika" width="80">
</p>

<h1 align="center">Orion Grafika ERP</h1>

<p align="center">
  Aplikasi manajemen percetakan: pesanan, produksi, kasir, stok bahan, dan keuangan dalam satu sistem web.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white" alt="Vite 7">
  <img src="https://img.shields.io/badge/PHPUnit-11-3C9CD7?logo=phpunit&logoColor=white" alt="PHPUnit 11">
</p>

## Preview

<p align="center">
  <img src="docs/reviews/assets/pwa-mobile-typography/monitoring-1366-after.png" alt="Halaman Monitoring Kasir di desktop 1366 px" width="100%">
</p>

<p align="center">
  <sub>Monitoring Kasir pada 1366 px. Tangkapan layar asli dari staging terisolasi dengan data sintetis, bukan mockup. Bukti visual lain ada di <a href="docs/reviews/">docs/reviews/</a>.</sub>
</p>

## Modul

| Area | Folder view | Isi |
| --- | --- | --- |
| Kasir | `kasir/` | Transaksi penjualan, monitoring transaksi, kelola kas |
| Penjualan | `penjualan/`, `quotation/`, `berkas-order/`, `konsumen/` | Order, penawaran, berkas order, konsumen, deposit |
| Produksi | `produksi/`, `spk/`, `qc/`, `finishing/`, `jasa-jahit/` | SPK, QC, finishing, jahit |
| Gudang dan stok | `pembelian-bahan/`, `kedatangan-bahan/`, `kartu_stok/`, `stock-opname/`, `waste/` | Pembelian bahan, kedatangan, kartu stok, opname, waste |
| Collecting dan Jersey | `collecting/`, `jersey/` | Collecting order dan produksi jersey |
| Keuangan | `akuntansi/`, `kas-kecil/`, `accounting-period/` | Jurnal, kas kecil, periode akuntansi, tarif listrik |
| Laporan dan master | `laporan/`, `master/`, `akses/`, `audit-log/`, `backup/`, `pengaturan/` | Laporan, master data, akses pengguna, audit log, backup, pengaturan |

## Teknologi

| Kebutuhan | Dipakai |
| --- | --- |
| PHP | ^8.2 |
| Framework | Laravel 12 |
| Database | MySQL/MariaDB |
| Tampilan | Blade, Bootstrap 5, Tailwind CSS 4 |
| Build aset | Vite 7 |
| Tes | PHPUnit 11 (suite `Unit` dan `Feature`) |

## Menjalankan di lokal

Butuh PHP 8.2+, Composer, Node.js dengan npm, dan MySQL/MariaDB.

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate
php artisan serve
```

Atur koneksi database di `.env` sebelum `migrate`. `.env.example` memakai SQLite; untuk MySQL/MariaDB isi `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` sesuai server lokal.

## Tes

```bash
php artisan test
```

Suite Feature butuh database MySQL terpisah dari data kerja. Arahkan `DB_*` ke database uji kosong sebelum menjalankan tes, jangan ke database produksi atau database kantor.

## Dokumentasi

Semua dokumen proyek ada di `docs/`. Indeksnya di [`docs/README.md`](docs/README.md), laporan audit dan review bertanggal di [`docs/reviews/`](docs/reviews/), arsip di [`docs/arsip/`](docs/arsip/). Root repo hanya menyimpan `README.md`, `AGENTS.md`, dan `CLAUDE.md`.

## Alur kerja

Perubahan dikerjakan di branch fitur, lalu di-PR ke `main`. `main` adalah branch default repo. Jangan push langsung ke `main`.
