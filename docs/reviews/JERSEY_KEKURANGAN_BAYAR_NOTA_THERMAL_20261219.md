# Daftar Pesanan Jersey — Kekurangan Bayar DP / Belum Lunas & Aksi Nota Thermal

Tanggal: 19 Desember 2026

## Tujuan

Di daftar Pesanan Jersey (`jersey.orders.index`), operator perlu langsung melihat order yang belum lunas beserta kekurangannya (khususnya DP yang masih kurang), lalu bisa mencetak nota thermal 58mm langsung dari baris order tanpa membuka detail lebih dulu.

## Perubahan

- `resources/views/jersey/orders/index.blade.php`
  - Kolom **Bayar** menampilkan badge status ditambah baris kekurangan di bawahnya saat `sisa_tagihan > 0`:
    - status `DP` → `Kurang Rp <sisa>` (amber)
    - status lain (mis. `Belum Bayar`) → `Belum bayar Rp <sisa>` (rose)
  - Nominal kekurangan mengikuti aturan `@bolehHarga` yang sama dengan kolom Total; role tanpa hak harga hanya melihat `Belum lunas` tanpa nominal.
  - Kolom **Aksi** memiliki dua tombol: `Detail` (tetap) dan `Nota Thermal` yang membuka `jersey.orders.print` format `thermal` di tab baru (`target="_blank" rel="noopener"`).
  - Lebar kolom Aksi desktop `w-24` → `w-28` agar dua tombol ikon muat.
- `resources/css/mobile-jersey.css` (hanya di dalam `@media screen and (max-width:767.98px)`)
  - Baris kekurangan dirapikan (`margin-top:4px; font-size:11px; line-height:1.3; white-space:normal`).
  - Sel aksi mobile memakai flex `justify-content:center; gap:8px` agar dua tombol tetap `min-height:44px` dan tidak menempel.
- `tests/Feature/JerseyDaftarTagihanNotaTest.php` (baru)
  - Daftar menampilkan `Belum bayar Rp 300.000` dan `Kurang Rp 200.000` untuk order DP, dan tidak menampilkan indikator kekurangan pada order Lunas.
  - Tautan nota thermal per order mengarah ke route `jersey.orders.print` format thermal dengan `target="_blank"`.
  - Halaman nota thermal menampilkan Total, Deposit/DP, Sisa Tagihan, dan header `Cache-Control` mengandung `no-store`.

Tidak ada perubahan pada business logic, perhitungan, route, model, controller, atau RBAC.

## Validasi

| Pemeriksaan | Hasil |
|---|---|
| `phpunit tests/Feature/JerseyDaftarTagihanNotaTest.php` (DB uji `percetakan_erp_v2maint_testing` @127.0.0.1:3307) | PASS — 3 tes / 19 assertion |
| `phpunit` gabungan Jersey (DaftarTagihanNota, SpkCetak, Akuntansi, OrderHttp) | PASS — 46 tes / 286 assertion |
| `npm run build` (Vite) | PASS — aset terkompilasi |
| `git diff --check` | PASS — tanpa whitespace error |
| Uji visual browser | NOT TESTED — tidak ada server staging Laravel/browser pada sesi ini |

## Catatan

- Halaman detail order (`jersey.orders.show`) dan nota thermal (`jersey.orders.print`) sudah ada sebelumnya; perubahan ini hanya menambah akses cetak thermal dari daftar dan indikator kekurangan di daftar.
- DB produksi `oriondb`, `.env`, atau server produksi tidak disentuh.
