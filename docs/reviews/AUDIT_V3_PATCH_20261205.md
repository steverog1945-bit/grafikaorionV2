# Audit Patch `audit-fixes-v3.patch` — Uji Staging & Keputusan Penerapan V2

- Tanggal: 5 Desember 2026
- Branch V2: `feat/fls280-finishing-v2` (HEAD awal `928cc546`)
- Staging terisolasi: worktree `orion-audit-v3` (branch `audit/v3-tmp`, basis `928cc546`), DB `percetakan_erp_audit_v3_testing` @ `127.0.0.1:3307`, MariaDB 10.4.32
- Data: sintetis/uji saja. Tidak ada akses ke `oriondb`, `.env` produksi, `C:\xampp\htdocs\grafikaorion`, sertifikat, atau backup produksi.
- Tidak ada merge/deploy.

## 1. Ringkasan keputusan

| # | Temuan patch | Keputusan | Alasan singkat |
|---|---|---|---|
| 1 | Locale default `id`, fallback `id`, faker `id_ID` | **TERAPKAN** | Aplikasi berbahasa Indonesia; hanya berlaku saat env tidak diisi. Suite uji sudah memaku `APP_LOCALE=id`. |
| 2 | Retensi `monitoring_events` + command + jadwal 03:15 + config | **TERAPKAN (butuh sign-off owner)** | Konsumen data hanya jendela 12 jam/30 hari (`MonitoringCetakService`) dan 90 hari (`MonitoringCetakEtaService`). Default retensi 90 hari tidak memotong data yang masih dipakai. Penghapusan tetap ireversibel. |
| 3 | `LacakNotaController` memakai perbandingan langsung (bukan `LOWER(TRIM(kolom))`) | **TERAPKAN** | `nomor_nota` `varchar(50)` collation `utf8mb4_unicode_ci`, punya unique index, 1.110 baris V2 tanpa huruf kecil beda dan tanpa spasi tepi. Query lama memaksa full scan pada halaman publik. |
| 4 | `PenjualanController::riwayat` memanggil `penandaRiwayat()` sekali | **TERAPKAN** | `penandaRiwayat()` murni (memanggil `bolehEdit()`), tanpa efek samping; hasil sama, query/komputasi separuh. |
| 5 | `SpkController::resolvePending` update bersyarat `status_spk='Pending'` | **TERAPKAN** | Menutup race dua operator; bila kalah balapan, pengguna diberi pesan error, bukan menimpa status. Diuji dengan simulasi balapan. |
| 6 | Backup streaming (`--result-file`), enkripsi JLA2 per 4 MB, timeout, shutdown handler, cek ukuran, offsite `writeStream` | **TERAPKAN DENGAN PERBAIKAN** | Menghilangkan dump utuh di memori. Patch asli membuat `backup:verify` **selalu GAGAL** untuk format JLA2 — ditemukan & diperbaiki (lihat §4). |
| 7 | Edit migrasi `2026_11_11_090000` (dedupe + `DEFAULT (UUID())`) | **TERAPKAN, ditambah migrasi baru** | Edit migrasi hanya berpengaruh pada instalasi baru; DB yang sudah ter-migrasi tidak berubah. Ditambah `2026_12_05_100000_add_default_uuid_to_konsumen_id_unique.php` agar default UUID juga terpasang di DB existing. |
| 8 | `KonsumenController` `join` → `leftJoin` | **DITOLAK** | `konsumen.id_golongan` `NOT NULL` + FK, 0 baris null/orphan. `LEFT JOIN` justru mengubah rencana jadi full scan 598 baris (bukti EXPLAIN), tanpa perubahan hasil. |
| 9 | Throttle `/hello` dan `/ping` agen monitoring `30,1` | **TERAPKAN** | Heartbeat agen 30 detik (2/menit); batas 30/menit longgar. `/event` sudah `120,1`. |
| 10 | Throttle unggah/hapus foto profil `10,1` | **TERAPKAN (catatan)** | Wajar untuk aksi manual. Kunci throttle per-IP, jadi banyak pengguna di satu NAT berbagi kuota; hanya endpoint foto. |
| 11 | Dokumentasi restore JLA2 | **TERAPKAN** | `docs/PANDUAN_DEPLOY_VPS.md` menjelaskan JLA1 vs JLA2 dan cara dekripsi. |

## 2. Bukti uji regresi

Perintah dasar (staging dan V2):

```powershell
$env:DB_CONNECTION="mysql"; $env:DB_HOST="127.0.0.1"; $env:DB_PORT="3307"
$env:DB_DATABASE="percetakan_erp_audit_v3_testing"; $env:DB_USERNAME="root"; $env:DB_PASSWORD=""
$env:MYSQLDUMP_PATH="C:\xampp\mysql\bin\mysqldump.exe"
php artisan test <berkas>
```

| Lingkungan | Cakupan | Hasil |
|---|---|---|
| Staging, tanpa patch (`928cc546`) | 20 berkas: Backup, Konsumen, SPK, Monitoring, Penjualan, User/Auth, Terjemahan | **148 tes, 492 assertion, 0 gagal** (warning baca `.env` sudah ada sebelumnya) |
| Staging, patch + perbaikan | 24 berkas (20 di atas + 4 berkas tes baru = 12 tes) | **160 tes, 522 assertion, 0 gagal** |
| Staging, 4 berkas tes baru saja | BackupStreaming, LacakNotaPencarian, MonitoringCetakRetensi, PerkuatanAudit | **12 tes, 30 assertion, lulus** |
| V2 setelah port | 25 berkas (di atas + `MatriksRuteKeamananTest`) | **157 lulus, 7 skip, 528 assertion, 0 gagal** |

`php -l` bersih untuk 18 berkas PHP; `git diff --check` bersih.

Catatan: "warning" pada keluaran tes adalah `file_get_contents(.env)` dari tes backup yang memang membaca `.env`; kondisi ini sudah ada pada baseline dan bukan kegagalan.

## 3. Bukti khusus migrasi konsumen

Database uji terpisah `percetakan_erp_audit_v3_dedup`:

1. Baris `Yanuar` dan ` yanuar ` (nama+telepon sama setelah normalisasi), baris duplikat dirujuk tabel anak ber-FK.
2. Jalankan migrasi hasil patch → **berhenti dengan pesan jelas** ("Konsumen ganda #2 ... sudah dirujuk data lain ... Gabungkan manual"), tidak ada data dihapus.
3. Hapus referensi anak, jalankan ulang → hanya duplikat yang dihapus; baris lain tetap; `id_unique` unik + `DEFAULT uuid()`.
4. `migrate:fresh` penuh pada DB kosong → sukses, termasuk `ALTER TABLE ... DEFAULT (UUID())` di MariaDB 10.4.32.
5. Simulasi DB existing (kolom `NOT NULL` tanpa default): `INSERT` tanpa `id_unique` gagal `ERROR 1364`; setelah migrasi baru `2026_12_05_100000`, `INSERT` berhasil dengan UUID otomatis.

Pemeriksaan read-only DB V2 `grafikaorionv2` (tanpa menulis):

| Objek | Hasil |
|---|---|
| `transaksi.nomor_nota` | `varchar(50)`, `utf8mb4_unicode_ci`, unique index `transaksi_nomor_nota_unique` |
| Data `nomor_nota` | 1.110 baris; 0 baris peka huruf kecil, 0 baris berspasi tepi |
| `konsumen.id_unique` | `char(36) NOT NULL`, default `NULL` (migrasi lama sudah jalan → perlu migrasi baru) |
| `konsumen.id_golongan` | `NOT NULL`, 0 null, 0 orphan |
| `monitoring_events` | 235 baris, 19 Nov–3 Des 2026; 0 baris > 90 hari |
| EXPLAIN konsumen | `JOIN`: 55 baris ref; `LEFT JOIN`: full scan 598 baris → dasar menolak leftJoin |

## 4. Perbaikan yang dilakukan terhadap patch asli

1. **`backup:verify` untuk JLA2 (bug nyata).** Patch hanya mengenali magic `JLA1`; backup baru ber-magic `JLA2` dianggap tidak berisi `CREATE TABLE`. Reproduksi: `backup:verify --tipe=manual` → `GAGAL ... Berisi CREATE TABLE: GAGAL`. Ditambahkan dekripsi potongan JLA2 (`bacaAwalJla2()` + `bacaPenuh()`) yang hanya membaca 1 MB pertama. Setelah perbaikan: `LULUS [manual] Backup terlihat utuh & bisa dibaca.` (semua cek ok).
2. **Diagnosis mysqldump.** `disableOutput()` dihapus; dengan `--result-file` stdout praktis kosong sehingga memori tetap datar, dan stderr tetap tersedia saat gagal.
3. **Anti-sisa plaintext.** Sebelum dump, berkas `*.tmp` lebih tua dari 1 jam dibersihkan; shutdown handler menghapus `.tmp` bila proses mati mendadak.
4. **Migrasi existing DB.** Ditambah migrasi baru untuk `DEFAULT (UUID())` (lihat §3.5).
5. **`KonsumenController` tidak diubah** (temuan #8 ditolak).

Bukti backup nyata di staging (DB uji ±190 KB dump):

```
Backup manual berhasil: ...backup_manual_20261205_105320.sql.enc (187,7 KB)
magic=JLA2 size=192143
LULUS [manual] Backup terlihat utuh & bisa dibaca.
- Berisi CREATE TABLE: ok
- Berisi tabel `transaksi`: ok
- Berisi tabel `bahan_baku`: ok
- Berisi tabel `users`: ok
```

Tidak ada `*.tmp` tersisa. Jalur JLA1 lama (`dekripsiDump`) tetap utuh untuk backup lama.

## 5. Bukti visual (browser nyata, staging terisolasi)

Server staging `http://127.0.0.1:8125`, DB sintetis `percetakan_erp_finishing_v2_testing`, browser Chrome-family melalui tool browse; halaman merespons 200 tanpa `SQLSTATE`/`Whoops`.

| Halaman | File | Ukuran |
|---|---|---|
| Data Konsumen | `docs/reviews/assets/audit-v3-20261205/konsumen-desktop.png` | 1800×1125 |
| SPK | `docs/reviews/assets/audit-v3-20261205/spk-desktop.png` | 1800×1125 |
| Backup | `docs/reviews/assets/audit-v3-20261205/backup-desktop.png` | 1800×1125 |

## 6. Risiko & catatan operasional

- **Retensi monitoring (ireversibel).** Default 90 hari. Bila owner ingin menyimpan lebih lama, set `MONITORING_CETAK_RETENSI_HARI`. Sign-off owner tetap diperlukan sebelum produksi.
- **Restore JLA2 manual.** Kunci `BACKUP_ENCRYPTION_KEY` wajib ada di password manager. JLA1 lama tetap bisa didekripsi dengan `dekripsiDump()`; JLA2 memakai `dekripsiBerkas()`. Komentar di `BackupService` menyebut `docs/RESTORE-BACKUP.md` yang **tidak ada** di repo — ikuti bagian restore di `docs/PANDUAN_DEPLOY_VPS.md`.
- **`DEFAULT (UUID())`** memerlukan MariaDB ≥ 10.2 atau MySQL ≥ 8.0.13. Lokal V2 MariaDB 10.4.32 sudah terbukti; periksa versi DB VPS sebelum deploy.
- **Throttle foto profil per-IP**, bukan per-pengguna. Dampak hanya bila banyak pengguna berbagi satu IP dan mengganti foto >10 kali/menit.
- **SPK double-click** pada tombol resolve kini menampilkan pesan "sudah diproses pengguna lain", bukan sukses palsu.
- **Locale**: perubahan hanya menyentuh nilai default saat env tidak diisi; tidak ada perubahan teks UI yang teramati.

## 7. Status

- **PASS**: regresi 157 tes V2 (7 skip), 12 tes baru, round-trip backup JLA2 + verify, migrasi fresh & existing, dedupe + guard FK, `php -l`, `git diff --check`.
- **NOT TESTED**: seluruh 233 berkas suite; backup seukuran produksi (~1,5 GB); offsite S3 live; restore nyata di VPS; UI mobile (patch ini bukan perubahan UI).
- **BLOCKED**: tidak ada. (Backup produksi `.sql` tetap tidak dibuat oleh agen.)

## 8. Berkas yang berubah di V2

```
.env.example
app/Console/Commands/BackupVerifyCommand.php
app/Console/Commands/MonitoringCetakBersihkanCommand.php        (baru)
app/Http/Controllers/LacakNotaController.php
app/Http/Controllers/PenjualanController.php
app/Http/Controllers/SpkController.php
app/Services/BackupService.php
config/app.php
config/backup.php
config/monitoring_cetak.php
database/migrations/2026_11_11_090000_add_id_unique_to_konsumen.php
database/migrations/2026_12_05_100000_add_default_uuid_to_konsumen_id_unique.php  (baru)
docs/PANDUAN_DEPLOY_VPS.md
routes/api.php
routes/console.php
routes/web.php
tests/Feature/BackupStreamingTest.php                            (baru)
tests/Feature/LacakNotaPencarianTest.php                         (baru)
tests/Feature/MonitoringCetakRetensiTest.php                     (baru)
tests/Feature/PerkuatanAuditTest.php                             (baru)
docs/reviews/AUDIT_V3_PATCH_20261205.md                          (laporan ini)
docs/reviews/assets/audit-v3-20261205/*.png                       (3 tangkapan layar)
```

Tidak ada perubahan pada business logic transaksi/stok/jurnal di luar empat perbaikan di atas. Tidak ada merge ke `main`, tidak ada deploy, dan database operasional tidak disentuh.
