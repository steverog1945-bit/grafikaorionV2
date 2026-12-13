# Perbaikan Non-Fungsional — Audit Staging 13 Desember 2026

Branch kerja: `audit/staging-2026-12-12` (dari `feat/fls280-finishing-v2` @ `d9692f4a`).
Lingkungan: worktree terisolasi `C:\Users\User\AppData\Local\Temp\opencode\maint-staging`,
DB sintetis `orion_pwa_staging_pr21` (MariaDB 127.0.0.1:3307), DB uji
`percetakan_erp_v2maint_testing`. Lokal `C:\xampp\htdocs\grafikaorionV2` dan
produksi `C:\xampp\htdocs\grafikaorion` tidak disentuh; tidak ada `.env`,
`oriondb`, kredensial, backup, atau server produksi yang dibaca/diubah.
Tidak ada push, merge, rebase, force-push, atau deploy.

## Ringkasan commit

| # | Commit | Isi | Diff |
|---|--------|-----|------|
| 1 | `83ee9d1c` | `.gitignore` berhenti melacak `bootstrap/cache/*.php` (2 file hasil composer dikeluarkan dari index) | 3 file |
| 2 | `5fb7a548` | `KonsumenController::index` `join` → `leftJoin`; `PenjualanCheckoutService::simpanHppMesinBaris` cache `Schema::hasColumn` per proses | +16/−6 |
| 3 | `952ff9b6` | Migration menghapus 4 index tunggal yang sudah tertutup index komposit | +77 |
| 4 | (commit ini) | Hapus `MasterController` (tanpa rute) + `SpkController::ambilSatu` & `::finishingPost` (tanpa rute/view) + laporan ini | lihat `git show` |

## Gerbang yang dipakai tiap commit

1. `preflight-staging.sh` — branch benar, DB staging benar, 124 tabel.
2. `php -l` seluruh file yang diubah.
3. Pint: file proyek **tidak** bersih di HEAD (preset Laravel default), jadi
   kriterianya "tidak ada fixer baru" — daftar fixer file sebelum vs sesudah
   perubahan dibandingkan dan harus sama.
4. PHPUnit penuh (`--no-coverage`) di DB uji: daftar tes gagal dibandingkan
   dengan baseline hari yang sama; tidak boleh ada nama tes baru.
5. `git diff --stat -- resources public package.json package-lock.json vite.config.js`
   harus kosong.
6. `php artisan route:list --json` dibandingkan dengan baseline: 474 route, 0 beda.
7. Snapshot kontrak 148 URL (HTML/JSON) pada user `ADMIN_ID=1`, dibandingkan
   per URL dengan snapshot HEAD pada waktu yang berdekatan.

## Catatan lingkungan uji (bukan regresi)

Suite penuh hari ini: 1.827 tes, 18 error, 103 gagal, 109 skipped. Daftar tes
yang gagal **identik** dengan run di commit dasar `d9692f4a` tanpa perubahan
apa pun. Penyebabnya aturan bisnis aplikasi: hari Minggu transaksi baru
diblokir, sehingga tes yang membuat order menerima 400 "Kasir belum dibuka!".
Baseline hari yang sama disimpan sebagai acuan perbandingan, bukan angka 0.

Halaman `/log-aplikasi` menampilkan isi `storage/logs/laravel.log` sehingga
berubah setiap suite dijalankan; URL itu dikecualikan dari perbandingan
kontrak. 147 URL lain dibandingkan apa adanya.

## Commit 1 — bootstrap/cache

`.gitignore` menambahkan `/bootstrap/cache/*.php` + pengecualian
`!bootstrap/cache/.gitignore`, dan `packages.php`/`services.php` hasil
`composer install` dikeluarkan dari index. Gerbang: route 0 beda.

## Commit 2 — query konsumen & guard skema checkout

`KonsumenController::index` sebelumnya `join('golongan_konsumen')`. Data
staging: 0 baris yatim, `id_golongan` NOT NULL, FK
`konsumen_id_golongan_foreign` ada — jadi `leftJoin` menghasilkan baris yang
sama. EXPLAIN sebelum: `ALL` + `Using temporary; Using filesort` + BNL join;
sesudah: `eq_ref` PRIMARY tanpa temporary. Hasil query 4 baris identik.

`PenjualanCheckoutService::simpanHppMesinBaris` dipanggil per baris nota dan
memanggil `Schema::hasColumn` 4 kali (masing-masing query ke
`information_schema`). Skema tidak berubah selama satu request, jadi hasilnya
di-cache pada properti statis `self::$kolomAda`. Nilai yang dipakai tetap sama.

Gerbang: suite 121 gagal identik baseline; kontrak 148 URL vs snapshot HEAD
(pengaruh perubahan di-stash) = 0 beda; route 474 = 0 beda; guard desktop kosong.

## Commit 3 — index redundan

Empat index tunggal tertutup index komposit berprefix sama:

| Tabel | Index dihapus | Penutup |
|-------|---------------|---------|
| `jurnal_umum` | `jurnal_umum_kode_akun_tgl_jurnal_index` (kode_akun, tgl_jurnal) | `jurnal_umum_akun_tgl_debet_kredit_index` |
| `pembayaran_riwayat` | `pembayaran_riwayat_id_transaksi_index` (id_transaksi) | `pembayaran_riwayat_cover`, `pembayaran_riwayat_nota_aktif_idx` |
| `transaksi_detail_bahan_pakai` | `..._id_detail_index` (id_detail) | `..._id_detail_id_bahan_index` |
| `harga_siap_cetak` | `..._id_produk_index` (id_produk) | `..._id_produk_id_golongan_index` |

Bukti: EXPLAIN tanpa dan dengan `IGNORE INDEX` memilih index komposit pada
semua jalur baca terkait (buku besar, rekap per nota, bahan pakai per detail,
harga per produk). Uji naik-turun di DB staging: `migrate` menghapus 4 index,
`migrate:rollback --step=1` membuatnya kembali persis, `migrate` lagi
menghapusnya; plan EXPLAIN pasca-drop identik dan 171 FK tetap utuh. Di DB uji,
`RefreshDatabase` menjalankan migrasi ini dan 4 index memang tidak ada.
Migration idempoten (guard `SHOW INDEX`).

## Commit 4 — kode mati

- `app/Http/Controllers/MasterController.php` dihapus: tidak ada rute,
  include, maupun tes yang merujuk kelas ini (rute `/master` memakai
  `Jersey\JerseyMasterController`). `route:list` tetap 474 baris.
- `SpkController::ambilSatu` dan `SpkController::finishingPost` dihapus: tidak
  ada rute, view, atau tes yang memanggilnya. `pastikanOrderDiterima` tetap
  dipakai method lain. `simpanFinishing` **tidak** dihapus karena dipakai
  `A3TanpaTierValidasiTest`.

## Yang sengaja belum dikerjakan (butuh keputusan)

- **Fase 3 — FK aditif.** Penambahan foreign key hanya aman kalau data
  produksi bebas baris yatim, dan data produksi tidak boleh diperiksa dari
  sini. Menambah FK tanpa bukti itu berisiko menggagalkan migrasi atau
  memblokir tulis. Perlu sesi terpisah dengan laporan yatim dari salinan DB
  yang disetujui operator.
- **Fase 5 — enum `status_spk`/`status_nota`.** Nilai yang sudah ada di
  produksi tidak bisa diverifikasi dari staging; constraint enum bisa menolak
  nilai lama. Perlu keputusan bisnis + daftar nilai aktual.
- **Keputusan bisnis yang masih terbuka** (dicatat, tidak diubah): sumber
  `total_terbayar` di monitoring kasir, saldo periode neraca, stok negatif
  koreksi bahan, minimum order, komponen listrik/overhead pada HPP.
- **Temuan Kritis K1** (`AccountingService::reversePenjualan` tidak membalik
  jurnal bersufiks `-susulan`/`-dari-penawaran`) tetap terbuka; perbaikannya
  menyentuh jalur uang dan harus disertai tes karakterisasi.

## Rollback

Setiap commit berdiri sendiri; `git revert <sha>` cukup untuk membatalkannya.
Untuk commit 3, jalankan `php artisan migrate:rollback --step=1` lebih dulu
(down() membuat ulang keempat index) atau biarkan `revert` lalu rollback
migrasi pada urutan yang sama.
