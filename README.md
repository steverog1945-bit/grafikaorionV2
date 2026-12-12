<p align="center">
  <img src="public/icons/icon-192.png" alt="Ikon Orion Grafika" width="76">
</p>

<h1 align="center">Orion Grafika ERP</h1>

<p align="center">
  Manajemen percetakan dari pesanan masuk sampai uang masuk: order, produksi, kasir, stok bahan, dan pembukuan.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white" alt="Vite 7">
  <img src="https://img.shields.io/badge/PHPUnit-11-3C9CD7?logo=phpunit&logoColor=white" alt="PHPUnit 11">
</p>

## Sekilas

Orion Grafika ERP menggabungkan pekerjaan harian percetakan yang biasanya terpencar di beberapa aplikasi dan buku catatan:

- Order dan penawaran pelanggan, termasuk berkas desain yang harus dicetak.
- SPK, QC, finishing, dan jahit, dengan stok bahan yang ikut terpotong.
- Kasir untuk transaksi langsung, nota, dan kelola kas harian.
- Kartu stok, pembelian bahan, kedatangan barang, stock opname, dan waste.
- Jurnal, kas kecil, periode akuntansi, serta laporan yang mengikuti transaksi.

Tampilan desktop dipakai untuk kerja administrasi. Pada ponsel, antarmuka menyesuaikan diri supaya kasir dan operator produksi tetap bisa bekerja dari lantai produksi.

## Tampilan

<p align="center">
  <img src="docs/readme-assets/preview-monitoring-kasir.png" alt="Monitoring Kasir di jendela peramban, 1366 px" width="100%">
</p>

<p align="center">
  <sub>Monitoring Kasir pada 1366 px: nota yang sudah dibuka kasir, status pembayaran, dan sisa tagihan dalam satu baris.</sub>
</p>

<table>
  <tr>
    <td width="50%">
      <img src="docs/readme-assets/preview-pembelian-bahan.png" alt="Pembelian bahan, 1366 px">
      <br><sub><b>Pembelian bahan.</b> Pemasok, item, dan total sebelum barang masuk gudang.</sub>
    </td>
    <td width="50%">
      <img src="docs/readme-assets/preview-kartu-stok.png" alt="Kartu stok, 1366 px">
      <br><sub><b>Kartu stok.</b> Mutasi masuk dan keluar tiap bahan, lengkap dengan saldo.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%">
      <img src="docs/readme-assets/preview-laporan-kas.png" alt="Laporan kas, 1366 px">
      <br><sub><b>Laporan kas.</b> Rekap sesi kas harian: tunai, transfer, selisih, dan saldo fisik.</sub>
    </td>
    <td width="50%">
      <img src="docs/readme-assets/preview-master-bahan-baku.png" alt="Master bahan baku, 1366 px">
      <br><sub><b>Master bahan baku.</b> Harga, satuan, dan stok minimum per bahan.</sub>
    </td>
  </tr>
</table>

<p align="center">
  <sub>Di ponsel, tampilan yang sama dipakai kasir dan operator saat bekerja di lantai produksi.</sub>
</p>

<table>
  <tr>
    <td width="33%" align="center">
      <img src="docs/readme-assets/mobile-kasir-antrean.png" alt="Antrean pesanan baru di ponsel, 390 px" width="250">
      <br><sub>Antrean pesanan baru</sub>
    </td>
    <td width="33%" align="center">
      <img src="docs/readme-assets/mobile-kelola-kas.png" alt="Kelola kas harian di ponsel, 390 px" width="250">
      <br><sub>Kelola kas harian</sub>
    </td>
    <td width="33%" align="center">
      <img src="docs/readme-assets/mobile-kas-kecil.png" alt="Kas kecil di ponsel, 390 px" width="250">
      <br><sub>Kas kecil</sub>
    </td>
  </tr>
</table>

<p align="center">
  <sub>Tangkapan layar asli dari staging terisolasi dengan data sintetis, dibingkai sebagai jendela peramban dan ponsel. Bukan mockup antarmuka. Berkas aslinya ada di <a href="docs/reviews/">docs/reviews/</a>.</sub>
</p>

## Modul

| Area | Folder view | Isi |
| --- | --- | --- |
| Kasir | `kasir/` | Transaksi penjualan, monitoring transaksi, kelola kas, daftar tunggu |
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

## Mulai cepat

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

## Struktur repo

| Folder | Isi |
| --- | --- |
| `app/` | Model, controller, service, support, dan rule validasi |
| `routes/web.php` | Seluruh route halaman |
| `resources/views/` | Blade per modul, satu folder per area |
| `resources/css/`, `resources/js/` | Sumber Vite untuk tampilan desktop dan mobile |
| `tests/` | Suite `Unit` dan `Feature` |
| `docs/` | Indeks di `docs/README.md`, laporan di `docs/reviews/`, arsip di `docs/arsip/` |

Root repo hanya menyimpan `README.md`, `AGENTS.md`, dan `CLAUDE.md`.

## Alur kerja

Perubahan dikerjakan di branch fitur, lalu di-PR ke `main`. `main` adalah branch default repo. Jangan push langsung ke `main`.
