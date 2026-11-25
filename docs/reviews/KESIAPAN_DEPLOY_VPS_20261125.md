# Kesiapan Deploy VPS — Penilaian Faktual V2

Tanggal: 25 November 2026
Branch: `sync/xampp-hybrid-t4a-20261116`
HEAD saat penilaian: `61aaecd0` (sebelum commit laporan ini)
Lingkungan: `C:\xampp\htdocs\grafikaorionV2` (Windows/XAMPP, PHP 8.2.12, Node 24.22.2, npm 11.19.1)
Produksi: **tidak disentuh**. Tidak ada akses `.env`, database `oriondb`, kredensial, server, atau backup produksi.

## Putusan

**BELUM SIAP GO — siap secara build, belum siap secara rilis.**

Kode dapat di-build dan lolos pemeriksaan statis, tetapi ada empat hal yang harus diselesaikan
sebelum deploy ke VPS dapat dinyatakan aman:

1. **18 commit terbaru belum ada di remote** — deploy dari GitHub tidak akan membawa perbaikan
   24–25 November (potong manual, thumbnail, pcs keranjang, error 500).
2. **Dua lineage repo berbeda** — `grafikaorionV2` dan `percetakan-app` sama-sama punya `main`;
   panduan deploy masih menyuruh clone `percetakan-app`, sedangkan pekerjaan V2 ada di repo
   `grafikaorionV2`. Harus dipilih satu sumber rilis.
3. **Full test suite belum dijalankan** (butuh MySQL `percetakan_erp_testing`) sehingga statusnya
   NOT TESTED, bukan PASS.
4. **Backup luar server belum aktif** — `BACKUP_SECONDARY_DISK` kosong secara bawaan; VPS hilang =
   backup hilang.

## Bukti yang dijalankan (PASS)

| Pemeriksaan | Perintah | Hasil |
|---|---|---|
| Sintaks PHP seluruh repo | `php -l` pada 778 file (app, config, routes, database, bootstrap, tests) | **PASS** — 0 gagal |
| Build frontend | `npm run build` | **PASS** — 484 modul, `public/build` terbentuk |
| Validitas composer | `composer validate --no-check-publish` | **PASS** |
| Dependensi platform | `composer check-platform-reqs` | **PASS** — semua ekstensi tersedia di PHP 8.2.12 |
| Kerentanan PHP | `composer audit` | **PASS** — 0 advisory |
| Kerentanan JS | `npm audit` | **PASS** — 0 (0 low/moderate/high/critical); temuan 11 kerentanan pada `AUDIT_P0_DEP_...20261117.md` sudah tidak berlaku |
| Unit test terkait | `phpunit tests/Unit/PotongManualGridTest.php tests/Unit/KonfigurasiFallbackTest.php` | **PASS** — 11 test, 32 assertion |
| Kompatibilitas migrasi MariaDB | grep 240 migrasi untuk `utf8mb4_0900`, `JSON_TABLE`, `GENERATED ALWAYS`, `CHECK (` | **PASS (statis)** — tidak ada sintaks khusus MySQL 8; collation `utf8mb4_unicode_ci` kompatibel MariaDB |
| Kebutuhan queue worker | grep `ShouldQueue`/`dispatch(` di `app/` | **PASS** — tidak ada job antrean; worker tidak diperlukan |
| Scheduler gagal-aman | `nota:audit-ai` tanpa `AI_NOTA_DRIVER` | **PASS** — berhenti dengan pesan petunjuk, bukan error |

## Cacat yang ditemukan dan diperbaiki dalam penilaian ini

`resources/css/premium-theme.css` baris 16–30 berisi duplikat pecahan komentar yang menempel ke
selector, menghasilkan selector invalid:

```
:is([data-brand-theme="premium"], [data-brand-theme="command-center"]) body , [data-brand-theme="command-center"] (preset disuntik BrandThemeService
```

Dampak: satu aturan dasar tema premium/command-center (letter-spacing, warna latar body) tidak
pernah diterapkan; Vite juga mengeluarkan peringatan `Invalid dangling combinator`. Diperbaiki
menjadi `:is(...) body {`, build ulang bersih tanpa peringatan. Tidak menyentuh desktop default
(tema premium/command-center hanya aktif bila dipilih di Pengaturan).

## Blocker rilis (harus diselesaikan owner)

| # | Blocker | Fakta | Tindakan |
|---|---|---|---|
| B1 | Commit belum di remote | `origin/sync/xampp-hybrid-t4a-20261116` = `c125b992`; HEAD = 18 commit di depannya | Push branch setelah owner setuju; atau merge ke `main` repo rilis |
| B2 | Sumber rilis ganda | `grafikaorionV2/main` (`fc5a78cd`) 155 commit di belakang HEAD; `origin/main` (`percetakan-app`) 14 commit yang **tidak** ada di HEAD (antara lain `CatatErrorKlien`, `LuasTagihService`, `public/default-thumbnail.png`) | Tetapkan satu repo + satu branch rilis. Jangan gabung dua lineage tanpa review; panduan `PANDUAN_DEPLOY_VPS.md` masih menunjuk `percetakan-app` |
| B3 | Full test suite NOT TESTED | 227 file test; `phpunit.xml` memakai MySQL `percetakan_erp_testing`, bukan SQLite | Jalankan suite di lingkungan sintetis terisolasi sebelum GO |
| B4 | Backup luar server | `BACKUP_SECONDARY_DISK` default kosong; disk `s3` butuh `league/flysystem-aws-s3-v3` yang belum ada di `composer.json` | Aktifkan snapshot VPS atau salinan S3/R2; uji `backup:run manual` + restore |
| B5 | Konfigurasi `.env` produksi belum diverifikasi | `.env.example` hanya memuat 43 dari 146 env yang dipakai kode; 105 tidak tercantum, termasuk `BACKUP_ENCRYPTION_KEY`, `MYSQLDUMP_PATH`, `SESSION_SECURE_COOKIE`, `AI_NOTA_*`, `ORION_PUBLIC_API_ENABLED` | Isi `.env` di VPS sesuai panduan + tambahan kunci backup; jangan salin path Windows (`BACKUP_SALINAN_PATH`) |
| B6 | Uji fungsional di server belum ada | Tidak ada smoke test browser/Laravel nyata untuk perbaikan 24–25 Nov | Setelah staging VPS hidup: login, kasir, potong manual 32×48, keranjang pcs, backup manual |

## Catatan konfigurasi yang perlu diperhatikan (bukan blocker)

- **Fallback DB bawaan berbahaya secara default**: `config/database.php` memakai `root`/`laravel`
  bila env tidak termuat. Di VPS, `.env` yang salah akan menghasilkan 500 yang sama seperti lokal,
  bukan pesan jelas. Pertimbangkan fail-fast saat `APP_ENV=production`.
- **`Env::disablePutenv()`** di `bootstrap/app.php` tetap aman di php-fpm; tidak mengubah perilaku
  normal, hanya mencegah kebocoran env antar-request.
- **PHP 8.2 vs panduan 8.3**: `composer.json` mensyaratkan `^8.2`; VPS boleh 8.3, tetapi uji ulang
  `composer check-platform-reqs` di server.
- **Node untuk build**: Vite 7 membutuhkan Node ≥ 20.19 / 22.12. Panduan tidak menyebut versi Node;
  pastikan VPS memenuhi sebelum `npm ci`.
- **`public/build` tidak masuk git** (benar); build wajib di VPS. `storage:link` wajib untuk unggahan.
- **Scheduler wajib cron** (`* * * * * php artisan schedule:run`): backup harian/mingguan/bulanan,
  `data:rapikan`, `audit:integritas`, `backup:verify`, `nota:audit-ai`, `log:periksa` tiap 15 menit.
- **`nota:audit-ai`** akan berhenti tanpa Ollama bila `AI_NOTA_DRIVER` diisi; biarkan kosong di VPS
  kecuali Ollama tersedia.
- **Alat Windows** (`tools/monitoring-agent/*.ps1`, `tools/sync-to-copy.ps1`, Task Scheduler
  `GrafikaOrion Scheduler`) tidak dipakai runtime di Linux dan tidak perlu dipindahkan.
- **Unggahan tidak masuk git**: `storage/app/public/**` (logo, profil, thumbnail, `default-thumbnail.png`)
  harus dipindahkan lewat arsip unggahan seperti di panduan langkah 8.4. Kode V2 sudah tidak
  merender `default-thumbnail.png` secara langsung (memakai komponen tile ekstensi), jadi
  ketiadaannya tidak lagi menghasilkan blok gelap.
- **`config/database.php` timezone sesi** disetel ke WIB; pastikan MariaDB VPS menerima `+07:00`.
- **240 migrasi** harus dijalankan `php artisan migrate --force` setelah impor data; jangan
  `migrate:fresh` di VPS.

## Status per kategori

- Build & sintaks: **PASS**
- Dependensi & kerentanan: **PASS**
- Kompatibilitas DB (statis): **PASS**
- Test suite penuh: **NOT TESTED**
- Konfigurasi produksi (`.env`, HTTPS, cron, storage): **NOT TESTED / menunggu owner**
- Backup & restore: **FAIL (belum aktif di luar VPS)**
- Rilis dari repo: **BLOCKED (B1, B2)**
- Uji fungsional server: **NOT TESTED**

## Kesimpulan

Aplikasi layak **dinaikkan ke staging VPS** untuk uji, tetapi **belum layak GO produksi**.
Urutan yang disarankan: tetapkan repo/branch rilis → push/merge → staging dengan DB sintetis →
jalankan full test suite di staging → aktifkan backup luar server → uji fungsional → baru GO.
