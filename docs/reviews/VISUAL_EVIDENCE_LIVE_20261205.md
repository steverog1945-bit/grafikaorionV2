# Bukti Visual Live — Chat Baca/Taskbar + Jersey Sublime (5 Des 2026)

Status: **PASS untuk bukti browser live di lingkungan demo terisolasi**; migrasi/produksi
tetap **NOT TESTED** dan bukan kewenangan agen ini.

Dokumen ini melengkapi `CHAT_JERSEY_SUBLIME_V2_PORT_20261205.md`. Screenshot di bawah
diambil dari aplikasi Laravel yang benar-benar berjalan (bukan fixture HTML, bukan gambar
hasil generasi), memakai data sintetis di database uji terisolasi.

## 1. Lingkungan bukti

| Item | Nilai |
|---|---|
| Aplikasi | Laravel V2 di `C:\xampp\htdocs\grafikaorionV2` |
| Server | `php -S 127.0.0.1:8124` dengan router demo yang memaksa env sintetis |
| `APP_ENV` | `demo` |
| Database | `percetakan_erp_finishing_v2_testing` @ `127.0.0.1:3307` |
| Guard | Skrip demo menolak jika nama DB/host/port tidak cocok |
| Peran login | Administrator (`demo`), rekan produksi (`rekan`) |
| Data | Sintetis: 1 order jersey, 2 bahan sublime, 3+1 pesan chat, 50 halaman monitoring |
| Commit source | `f200d275` (branch `feat/fls280-finishing-v2`; dasar `67006517`) |
| Browser | Microsoft Edge terhubung lewat browse/CDP; viewport 1440×900 dan 390×844 (emulasi) |

Tidak ada akses ke `oriondb`, `.env` produksi, `C:\xampp\htdocs\grafikaorion`, sertifikat,
atau backup. Tidak ada merge/deploy.

## 2. Data master aktual dari `grafikaorionv2`

Dibaca **read-only** dari database dev V2 untuk mengoreksi satuan demo:

| Bahan | Kode | `satuan_stok` | `nilai_konversi` | Roll | Harga rata-rata | Stok saat dibaca |
|---|---|---|---|---|---|---|
| SUBLIME PAPER | `SB` | **roll** | **160** | 1,6 m × 100 m = 160 m² | Rp 656.886,34/roll | 14,9816 roll |
| TINTA SUBLIME (CMYK) | `TNT-SUBLIME` | **liter** | 1000 | — | Rp 620.000/liter | 1,9934 liter |

BOM produk `Sublime Paper` memakai `(P*L)/10000` (m²), dan produk lanyard `Q*0.022` m²/pcs.
Artinya produksi menghitung **m²**, sedangkan stok disimpan dalam **roll** dengan konversi
160 m²/roll. Demo sebelumnya memakai `lembar`/`ml` dan sudah dikoreksi.

## 3. Pemakaian dicocokkan dengan Monitoring Cetak ESPON F7270

`monitoring_events` menyimpan jumlah halaman cetak per mesin (ESPON F7270 = printer
`EPSON SC-F7200 Series Comm Driver`). Pemetaan yang dipakai pada demo:

```
1 halaman cetak = lebar roll 1,6 m x 1 m panjang = 1,6 m2
50 halaman      = 80 m2
80 m2 / 160 m2  = 0,50 roll
```

- Order demo `JRS-DEMO-001` (50 pcs) memakai **0,50 roll** SUBLIME PAPER.
- Monitoring F7270 untuk order demo berisi **50 halaman** (event `completed`,
  dokumen `JRS-DEMO-001 - 50 pcs`) → 80 m² → 0,50 roll.
- Tinta sublime dicatat **0,12 liter** (120 ml).
- UI kini menampilkan satuan stok + padanan m²: `0,25 roll (≈ 40,00 m²)`, dan opsi
  `SUBLIME PAPER (roll, 1 roll = 160 m², stok 15,00)`.

Catatan: `monitoring_events` tidak menyimpan panjang halaman; asumsi 1 m/halaman di atas
adalah jembatan yang dipakai demo. Jika panjang aktual per halaman berbeda, qty m²/roll
diskalakan dengan rumus yang sama (halaman × 1,6 m²).

## 4. Screenshot (file PNG nyata)

Semua file ada di `docs/reviews/assets/live-20261205/` dan sudah diverifikasi sebagai PNG
valid (dimensi dibaca dengan `System.Drawing`).

| # | File | Peran | Route | Viewport | Isi |
|---|---|---|---|---|---|
| 01 | `01-mobile-390-jersey-sublime-roll-full.png` | Administrator | `/jersey/{order}` | 390×844 (DPR 2, full page) | Halaman order + kartu sublime satuan roll |
| 02 | `02-mobile-390-jersey-sublime-card.png` | Administrator | `/jersey/{order}` | 390×844 | Kartu pemakaian: roll, m², hint monitoring |
| 03 | `03-mobile-390-chat-read-receipt.png` | Administrator | `/jersey/{order}` | 390×844 | Panel chat + label `✓ Dibaca` |
| 04 | `04-desktop-1440-jersey-sublime-roll-before.png` | Administrator | `/jersey/{order}` | 1440×900 | Pemakaian awal 0,25 roll + 0,12 liter |
| 05 | `05-desktop-1440-jersey-sublime-roll-after-selesai.png` | Administrator | `/jersey/{order}` | 1440×900 | Dua baris 0,25 roll; total 0,50 roll |
| 06 | `06-desktop-1440-kartu-stok-sublime-roll.png` | Administrator | `/kartu-stok/{bahan}` | 1440×900 | Mutasi `OUT 0,5 roll`, stok 15 → 14,5 |
| 07 | `07-desktop-1440-chat-read-receipt.png` | Administrator | `/jersey/{order}` | 1440×900 | Chat terbuka, `✓ Dibaca` |
| 08 | `08-desktop-1440-chat-badge.png` | Administrator | `/jersey/{order}` | 1440×900 | Badge taskbar `1`, notifikasi in-app |
| 09 | `09-desktop-1440-chat-after-read.png` | Administrator | `/jersey/{order}` | 1440×900 | Badge kembali 0 setelah dibaca |
| 10 | `10-desktop-1440-jersey-full-after-selesai.png` | Administrator | `/jersey/{order}` | 1440×900 (full page) | Status `Selesai` + kartu sublime |

Screenshot 01, 03, 07, 08, dan 09 sengaja dari sesi yang sama; 03 (mobile) dan 07
(desktop) memperlihatkan label baca yang sama pada pesan yang dikirim.

## 5. Bukti efek database (setelah status `selesai`)

Diambil read-only dari DB demo setelah aksi browser:

```
order=JRS-DEMO-001 status=selesai stok_dipotong_at=2026-12-05 10:35:48
SB  SUBLIME PAPER        stok=14.5000 roll  (awal 15.0000)
TNT TINTA SUBLIME CMYK   stok=4.8800  liter (awal 5.0000)

kartu_stok:
  OUT id_bahan=14 qty=0.5000  sebelum=15.0000 sesudah=14.5000 ref=JRS-DEMO-001-SUBLIME
  OUT id_bahan=15 qty=0.1200  sebelum=5.0000  sesudah=4.8800  ref=JRS-DEMO-001-SUBLIME

snapshot:
  id_bahan=14 qty=0.5000 biaya=328.443,17
  id_bahan=15 qty=0.1200 biaya=74.400,00

HPP 5000 = 402.843,17 (Dr)
Persediaan 1200 = -402.843,17 (Cr)
monitoring F7270: 50 halaman = 80 m2 = 0,5 roll
```

Ini membuktikan pemakaian yang dicatat lewat UI memotong stok dalam **roll/liter**,
masuk `kartu_stok`, dan dijurnal tanpa menyentuh logika kain.

## 6. Validasi

| Pemeriksaan | Hasil |
|---|---|
| Staging `JerseySublimeStokTest` (satuan roll/liter) | **PASS** 4/4, 50 assertion (warning manifest build staging) |
| V2 `JerseySublimeStokTest` (satuan roll/liter) | **PASS** 4/4, 50 assertion |
| V2 `JerseyOrderHttpTest` (regresi halaman detail) | **PASS** 15/15, 81 assertion |
| `php -l` controller/migration | **PASS** |
| Browser live desktop + mobile | **PASS** (10 PNG di atas) |
| Migrasi di V2/produksi | **NOT TESTED** — operator |
| Uji di ponsel fisik | **NOT TESTED** — viewport emulasi |

## 7. Batasan

- Seluruh data demo sintetis; bukan data pelanggan nyata.
- Pemetaan halaman → m² memakai asumsi 1 m panjang per halaman karena monitoring tidak
  menyimpan dimensi halaman. Angka stok tetap konsisten dengan qty m² yang dipilih.
- Halaman `/monitoring-cetak` tidak difoto karena agent monitoring tidak berjalan di
  lingkungan demo; angka 50 halaman diverifikasi langsung dari tabel `monitoring_events`.
- Notifikasi saat aplikasi benar-benar tertutup tetap belum ada (butuh Web Push + SW).
- Produksi tidak disentuh; merge/deploy tidak dilakukan.
