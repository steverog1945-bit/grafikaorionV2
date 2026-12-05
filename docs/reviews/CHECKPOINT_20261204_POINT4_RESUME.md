# CHECKPOINT — lanjutkan besok (Punkt 4+)

Tanggal: 2026-12-04 (hari ini). Sesi berikutnya mulai dari sini, **jangan mulai ulang**.

## Posisi
- **Repo/branch:** `C:\xampp\htdocs\grafikaorionV2`, branch `feat/fls280-finishing-v2`.
- **HEAD lokal == remote** (`grafikaorionV2`): `283191b22081e8ee5218eadf32dbe1d104387344`.
- Push sudah terverifikasi. Merge/deploy **tidak** dilakukan. Produksi **tidak disentuh**.
- Tidak ada akses `oriondb`, `.env`, kredensial, server, backup produksi, sertifikat.
  Tidak ada `migrate`/seeder/artisan yang menyentuh DB/rahasia produksi; test hanya DB
  sintetis terisolasi (`percetakan_erp_finishing_v2_testing`, 127.0.0.1:3307).

## Yang SUDAH selesai
- **Q1 Point 3 mode aman → V2**: `PemakaianAktualService`, migrasi `2026_12_03_150000_bahan_aktual_produksi`
  (`qty_estimasi`,`is_aktual`), rute `produksi.bahan-data`/`bahan-aktual`/`pemakaian-bersama`, controller,
  UI, test. Commit `020d2f6d`. Laporan `docs/reviews/POINT3_BAHAN_AKTUAL_AMAN_V2.md`.
  - **Mode aman default**: hanya `bahan_baku.stok`, `kartu_stok`, `transaksi_detail_bahan_pakai.qty_pakai/
    qty_estimasi/is_aktual`. `hpp_snapshot`/`jurnal_umum` tidak disentuh kecuali `$sesuaikanHpp=true`.
    `pemakaianBersama` stok OUT + `kartu_stok PAKAI-BERSAMA`, tanpa jurnal. Selisih nilai → Stock Opname.
  - **`php artisan migrate` BELUM dijalankan** (kewenangan owner; test hijau via terisolasi).
- **FLS280 `lebihan` prefill**: `nama_file` "100x50 lebihan" → prefill `Lebihan 2,5 cm` (dropdown kosong,
  opsi terlihat, tidak menimpa, skip edit); **Mata Ayam Pojok (Standar) 4 pojok tetap disuntik server**;
  `harga=0`,`ubah_ukuran=0`. Alias `lebihan→Lebihan 2,5 cm` migrasi `2026_12_04_090000_...` + seeder.
  Commit `b7d13536`. Laporan `docs/reviews/FLS280_LEBIHAN_PREFILL.md`.
- **Q2 rekonsiliasi nota sudah cetak**: lihat laporan; `nota_edit_request` + `applyApprovedEdit` /
  `editLangsung`, reversal stok + jurnal kontra, nota pengganti koreksi manual, nota lama Dibatalkan;
  diblokir bila `status_spk=Selesai`/`Sudah Diambil`; koreksi metode `KoreksiPembayaranService`; Point 3.
- **Q3 Keterangan/metode selalu Tunai di input pembayaran**: `form_pembayaran` `pilihSubMetode` →
  `radio.checked=true` + `onMetodePembayaranChange()`. Commit `283191b2`. Laporan
  `docs/reviews/METODE_PEMBAYARAN_SUBMETODE_SYNC.md`. Tidak terkait koreksi metode. Nota `ORG-20261202-024`
  produksi tidak diverifikasi. **KasSesiTest** 1 test GAGAL di env ini pada HEAD tanpa perubahan Q3
  (kemungkinan kondisi waktu/DB uji; bukan regresi).

## Backup database (permintaan user saat ini)
- **Backup production V2 TIDAK dibuat** oleh agen: tidak ada akses `oriondb`/`.env`, dan tidak boleh
  menyalin kredensial. 
- Skrip siap pakai untuk USER menjalankan sendiri (membaca env `DB_*`, **tidak** membaca `.env`, read-only,
  `--single-transaction`, `--no-tablespaces`, `--routines`, `--triggers`, password via `MYSQL_PWD`,
  tolak `oriondb` kecuali flag eksplisit; `mysqldump`, `C:\xampp\mysql\bin\mysqldump.exe` fallback):
  `tools/backup-v2-database.ps1`, `tools/backup-v2-database.sh`. Output `backups/<db>-<stamp>-backup.sql`
  (`backups/` gitignored).
- Bukti perintah berfungsi (HANYA DB sintetis terisolasi, bukan produksi):
  `C:\xampp\htdocs\grafikaorionV2\backups\v2-test-percetakan_erp_finishing_v2_testing-20261204-180155.sql`
  (MariaDB dump 10.4.32, ~387 KB). Bukan backup V2 produksi.
- `php artisan backup:run` tidak dijalankan (artisan menyentuh DB/rahasia; kewenangan owner).

## Point 4 dan seterusnya — lanjut besok
- User bilang **Point 4+ akan dilanjut besok**. Point 4 **belum didefinisikan** di sesi ini; jangan
  menebak scope. Tanyakan user dulu atau lanjutkan dari instruksi besok.
- Baca `docs/reviews/POINT3_BAHAN_AKTUAL_AMAN_V2.md`, `docs/reviews/FLS280_LEBIHAN_PREFILL.md`,
  `docs/reviews/METODE_PEMBAYARAN_SUBMETODE_SYNC.md`, dan `docs/reviews/KOREKSI_METODE_PEMBAYARAN_NOTA.md`.

## Uji silang staging (2026-12-05)
- Point 3 dibandingkan dengan staging HEAD `fade139d` / commit Point 3 `8bba631a`: service,
  migrasi, controller, route, dan test **identik secara logika** (beda komentar/whitespace saja).
- Test staging di DB sintetis terpisah `percetakan_erp_staging_testing` (127.0.0.1:3307):
  `PemakaianAktualServiceTest` 4/4 (49), `KasSesiTest` 7/7 (50), `Tahap3OutdoorMinTest` 10/10 (56).
- Satu perbaikan data uji diport ke V2: `KasSesiTest` helper `bayar()` sekarang menulis
  `status_order = 'Diterima Kasir'` (penyebab kegagalan closing-test sebelumnya). V2 `KasSesiTest`
  kini **7/7 (50)**. Tidak ada perubahan kode aplikasi.
- Divergensi di luar Point 3 yang **belum** diubah: V2 masih menguji hard-block 422 minimum order,
  staging sudah memakai minimum digilir ke baris (paritas erpV3). Perlu keputusan owner; jangan ubah
  business logic tanpa instruksi.
- Alur yang diminta owner untuk lanjutan: **uji di staging dulu, baru port ke V2**.

## Hygiene
- Untracked pre-existing tidak disentuh & tidak di-commit: `public/grafikaorionV2/` (banyak nested kopi),
  `storage/app/public/profil/*.jpg`, `tools/monitoring-agent/installing.txt`, docs rekonsiliasi/laporan
  untracked lain, `tools/backup-v2-database.*`, `backups/`. `git diff --check` bersih.
- Kejujuran sesi lalu: `tests/Feature/PemakaianAktualServiceTest.php` sebelumnya untracked & belum
  di-commit di V2, tidak dapat dipulihkan; sekarang di-commit versi staging hijau.

## Lingkungan test (besok)
- `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3307 DB_DATABASE=percetakan_erp_finishing_v2_testing
  DB_USERNAME=root DB_PASSWORD=`; phpunit sequential; `C:\xampp\mysql\bin` PATH untuk BackupOffsiteTest;
  `npm run build`; `php artisan view:clear`.
