# Chat Taskbar/Read/Motion + Jersey Sublime — Port V2 (5 Des 2026)

Status: **SELESAI untuk scope kode, uji otomatis, dan bukti browser live di demo terisolasi**;
migrasi database di V2/produksi belum dijalankan (NOT TESTED / menunggu operator).
Bukti visual: `docs/reviews/VISUAL_EVIDENCE_LIVE_20261205.md`.

## Ringkasan

Dua kelompok fitur yang sebelumnya hanya ada di staging kini diport ke V2:

1. **Chat tim** — badge taskbar, notifikasi OS, status "sudah dibaca", dan motion buka/tutup.
2. **Jersey Sublime** — potong stok Sublime Paper + Tinta Sublime saat order diproses/selesai,
   laporan pengeluaran (`kartu_stok`), pembukuan HPP, pengembalian saat batal, dan **UI
   pencatatan pemakaian** di halaman detail order.

Pekerjaan dilakukan dengan urutan wajib owner: **staging dulu → uji → port V2**.
Staging (`orion-fls280-staging`) menjalankan 4/4 test Jersey Sublime (50 assertion) sebelum
port. V2 menjalankan hasil yang sama 4/4 (50 assertion). Koreksi satuan (5 Des 2026) diuji
ulang di staging pada commit `741021ae`, lalu di V2: 4/4 (50 assertion) di kedua tempat.

## 1. Chat (taskbar + status baca + motion)

Sumber: `app/Http/Controllers/ChatController.php`, `resources/views/layouts/_chat-sticky.blade.php`,
`resources/css/chat-sticky.css` (identik dengan staging, kecuali perbaikan encoding UTF-8).

- **Status baca**: `bentuk()` mengembalikan `dibaca`, `dibaca_total`, `sudah_dibaca` untuk
  pesan milik sendiri. Dihitung dari watermark `chat_baca.id_pesan_terakhir` per penerima
  (DM / role / broadcast), dengan cache per request (`petaBacaCache`, `penerimaBacaCache`).
- **Taskbar**: `navigator.setAppBadge(n)` / `clearAppBadge()`, judul tab `(n) Chat Tim - ...`,
  dan `Notification` OS saat tab tidak fokus. Notifikasi lama ditutup saat jumlah belum
  dibaca kembali 0 (`tutupNotifAktif`).
- **Polling**: `muatChat()` tetap berjalan saat tab tersembunyi supaya badge/notifikasi
  update; penandaan baca hanya saat chat benar-benar terlihat (`visible` + panel `sk-open`).
- **Label**: `Terkirim` / `✓ Dibaca` / `✓✓ Dibaca x/y` / `✓✓ Dibaca semua`.
- **Motion**: `sk-chat-in` / `sk-chat-out` dengan `sk-closing`, panel `sk-panel`
  slide+fade, `inert`, `aria-hidden`, dan `prefers-reduced-motion`.

Batas yang tetap ada: aplikasi benar-benar tertutup (bukan sekadar tab tidak fokus)
membutuhkan Web Push + service worker; itu **belum** diimplementasikan.

## 2. Jersey Sublime Paper + Tinta Sublime

### Berkas baru

- `app/Services/JerseySublimeStokService.php` — additive, tidak menyentuh logika kain.
- `database/migrations/2026_12_03_170000_jersey_sublime_stok.php`
  — tabel `jersey_sublime_usage` dan `jersey_sublime_potong_stok`.
- `tests/Feature/JerseySublimeStokTest.php` — 4 test / 50 assertion.

### Perubahan

- `app/Services/JerseyStokService.php` — `potong()` memanggil `JerseySublimeStokService::potong()`;
  `kembalikan()` memanggil `JerseySublimeStokService::kembalikan()` termasuk saat potongan kain kosong.
- `app/Http/Controllers/Jersey/JerseyOrderController.php` — `storeSublimeUsage()` + data kartu
  pada `show()`.
- `routes/web.php` — `POST /jersey/orders/{order}/sublime-usage` (`jersey.orders.sublime-usage`).
- `resources/views/jersey/orders/show.blade.php` — kartu "Pemakaian Sublime Paper & Tinta Sublime":
  daftar pemakaian + form qty aktual/estimasi/catatan.

### Perilaku

- **Satuan mengikuti Master Bahan** (diverifikasi dari `grafikaorionv2`): `SUBLIME PAPER`
  (SB) = **roll** dengan `nilai_konversi = 160` (1 roll = 1,6 m × 100 m = 160 m²) dan
  harga Rp 656.886,34/roll; `TINTA SUBLIME` = **liter**. Demo lama yang memakai
  lembar/ml sudah dikoreksi.
- UI kartu menampilkan satuan stok + padanan m² (`0,25 roll (≈ 40,00 m²)`) dan opsi
  `1 roll = 160 m²`, serta mengarahkan pencocokan ke Monitoring Cetak ESPON F7270.
- Sumber pemakaian eksplisit per order (`jersey_sublime_usage`); tidak ada rasio yang ditebak.
- Tanpa baris usage: tidak ada perubahan stok/jurnal (test Jersey lama tetap lulus).
- Saat order `proses/selesai/diambil` dan `JerseyStokService::potong()` jalan:
  `bahan_baku.stok` berkurang, `kartu_stok OUT` (`referensi = {no_order}-SUBLIME`),
  snapshot `jersey_sublime_potong_stok`, HPP `Dr 5000 / Cr 1200` via `postHppJersey`.
- Batal/ubah status: `kartu_stok IN` (`{no_order}-SUBLIME-KEMBALI`), reversal HPP, snapshot dihapus.
- Guard anti-dobel: snapshot per order + `stok_dipotong_at`.
- Laporan: `kartu_stok`, `kartu-stok.detail`, `laporan.pemakaian-bahan`,
  `laporan.stok-bahan`, `laporan.belanja-bahan`, `laporan.biaya-tinta` — memakai data yang sama.
- UI otomatis tidak tampil bila tabel belum ada (`Schema::hasTable`), dan submit menolak
  dengan pesan jelas bila migration belum dijalankan.

## Validasi

| Pemeriksaan | Hasil |
|---|---|
| Staging `JerseySublimeStokTest` (sebelum port, termasuk test HTTP UI) | **PASS** 4/4, 50 assertion |
| V2 `JerseySublimeStokTest` | **PASS** 4/4, 50 assertion |
| V2 `JerseyOrderHttpTest` | **PASS** 15/15, 81 assertion |
| V2 `JerseyE2ETest` | **PASS** 7/7, 52 assertion |
| V2 `JerseyPotongStokTest` | **PASS** 5/5, 17 assertion |
| V2 `JerseyAkuntansiTest` | **PASS** 14/14, 63 assertion |
| V2 `ChatStickyNoteV2Test` | **PASS** 29/29, 150 assertion |
| V2 `ChatBerkasTest` | **PASS** 13/13, 59 assertion |
| V2 `ChatTempelGambarDanSuaraTest` | **PASS** 3/3, 14 assertion |
| `npm run build` (Vite) | **PASS** |
| `php -l` berkas PHP yang berubah | **PASS** |
| `git diff --check` (V2 & staging) | bersih |
| Browser visual (badge taskbar, motion, kartu sublime) | **PASS** — 10 PNG di `docs/reviews/assets/live-20261205/`, lihat `VISUAL_EVIDENCE_LIVE_20261205.md` |
| Migrasi di V2/produksi | **NOT TESTED** — operator harus menjalankan `php artisan migrate` di lingkungan terisolasi |

## Risiko / batasan

- Migrasi belum dijalankan oleh agen (sesuai batas keselamatan). Sebelum migrasi, UI sublime
  tidak muncul dan route menolak dengan pesan.
- Pemetaan halaman Monitoring F7270 → m² memakai asumsi 1 m panjang per halaman
  (lebar roll 1,6 m). Monitoring tidak menyimpan dimensi halaman; jika panjang aktual
  berbeda, qty m²/roll diskalakan dengan rumus yang sama.
- Uji browser memakai viewport emulasi 390×844, bukan ponsel fisik.
- Notifikasi saat aplikasi benar-benar tertutup tetap butuh Web Push + service worker.
- Perubahan chat menyentuh file yang sama dengan fitur sticky; diff desktop = penambahan
  fitur yang diminta owner, bukan perubahan layout lain.
- Produksi tidak disentuh; merge/deploy tidak dilakukan.
