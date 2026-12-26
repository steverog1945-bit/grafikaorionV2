# Audit Keamanan Orion Grafika ERP — FASE 2 (Source Review, Uji Terisolasi & Checklist Deploy VPS)

- Tanggal: 25 Desember 2026
- Repo: `C:\xampp\htdocs\grafikaorionV2`
- Branch: `feat/fls280-finishing-v2`
- HEAD lokal: `c72d5193e580f37916bbf3f5d344f30223fb38c3` (`feat(penjualan): batalkan item tertentu dalam nota khusus Administrator`)
- FASE 1: `docs/audit/inventory.md` (477 route, 217 view, 194 Blade)
- Status perubahan kode aplikasi: **SEMUA TEMUAN DITUTUP DI WORKING TREE (26 Desember 2026)** — F-01..F-06 diperbaiki, R-01 lockout API disamakan dengan web, R-02 terverifikasi lokal dengan `mysqldump`; ditambah perbaikan akses Administrator, tampilan rincian finishing di detail transaksi/laporan/kasir, dan optimasi query `AppSetting`. Semua belum di-commit. Panduan deploy Hostinger: `docs/deploy/HOSTINGER.md`.
- Keputusan deploy: **SIAP DEPLOY DARI SISI KODE & SUITE LOKAL (PASS)** — masih wajib review/commit owner, verifikasi konfigurasi produksi, dan restore drill backup di VPS/staging (lihat §7).

---

## 1. Ruang Lingkup, Metode, dan Batasan

Yang diaudit:

1. Middleware inti & RBAC: `CheckMenuAccess`, `Izin`, `AksesHarga`, `HanyaAdministrator`, `PastikanUserAktif`, `RestrictInputOnlyRoles`, `ApiAuth`, `ApiRbac`, `ApiPreparationGate`, `MonitoringCetakAgent`, `ThrottleWriteRequests`, `HeaderKeamanan`.
2. Autentikasi web & API: `AuthController`, `Api\AuthController`, `ApiTokenService`, rate limiter, lockout, rotasi sesi/token.
3. Otorisasi rute & aksi: `config/menu_access.php`, `routes/web.php`, `routes/api.php`, `routes/console.php` (route list hasil FASE 1), controller manajemen akses/user/menu/backup/pengaturan.
4. Kebocoran data/PII: endpoint `StickyNoteController`, API dashboard/KPI, API produk/penjualan, export/print (`laporan`, `kasir/print-opsi`), berkas privat.
5. Upload & penyimpanan berkas: `BerkasAman`, `BerkasDesain`, `ChatBerkas`, `SettingAplikasiController`, `PostinganController`, `PenjualanController`, `JerseyOrderController`, `CollectingController`, `KasKecilController`, `JerseyFinanceController`, `LandingPageBuilderController`, `UserController::uploadFoto`.
6. XSS/Blade: seluruh `{!! !!}` di inventaris FASE 1 + `HtmlBersih`; hanya variabel CSS/atribut internal dan sanitasi daftar-putih yang ditemukan (belum ada XSS langsung; sebagian variabel builder belum ditelaah mendalam — lihat §6).
7. Rute publik/tanpa auth: `/`, `/login`, `/masuk`, `/baca/{slug}`, `/lacak-nota`, `/landing-page`, `/manifest.webmanifest`, `/sw.js`, `/up`, `/storage/{path}` (signed), `POST /api/auth/token`.
8. Dependensi: `composer audit` dan `npm audit --omit=dev`.
9. Lingkungan uji sintetis terisolasi:
   - MariaDB 10.4.32 pada `127.0.0.1:3307`, database `percetakan_erp_v2maint_testing` (bukan `oriondb`, bukan DB produksi).
   - `php artisan config:clear` dijalankan sebelum suite.
   - Env eksplisit: `APP_ENV=testing`, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=percetakan_erp_v2maint_testing`, `DB_USERNAME=root`, `DB_PASSWORD=` (`.env.testing` untracked).
   - Test memakai `RefreshDatabase` / transaksi; hanya data sintetis.

Batasan (tetap dihormati):

- Tidak membaca `.env` produksi, tidak mengakses `C:\xampp\htdocs\grafikaorion`, tidak menyentuh `oriondb`, kredensial, server, atau backup produksi.
- Tidak mengirim email/notifikasi/transaksi sungguhan.
- Tidak mengubah kode aplikasi, tidak commit/push/merge/deploy.
- Nilai konfigurasi produksi (`APP_DEBUG`, `APP_KEY`, flag API/checkout/monitoring) dan isi `role_permissions` produksi **BELUM DIVERIFIKASI**.

---

## 2. Ringkasan Eksekutif

- Kontrol keamanan dasar yang sudah baik: login web memakai CAPTCHA setelah 3 gagal + lockout 10 gagal/15 menit per IP & username + regenerasi sesi; token API 256-bit, hanya hash SHA-256 tersimpan, rotasi atomik, kedaluwarsa eksplisit (default 24 jam), fail-closed; `ApiPreparationGate` menolak 503 saat API publik nonaktif; `ApiRbac` fail-closed; `CheckMenuAccess` fail-closed untuk rute tak terpetakan; halaman sensitif (`setting-akses`, `menu-editor`, tema/topbar, pengaturan desainer, backup jalankan, log akses, approval) diberi `hanya.admin` atau validasi peran; upload utama memakai `image|mimes` dan helper `BerkasAman`/`ChatBerkas`; `{!! !!}` disaring `HtmlBersih`; `.env`/dump/backup tidak ter-track git.
- Namun ditemukan **4 temuan kewenangan/kebocoran data yang terbukti dapat direproduksi** (2 Medium, 1 Medium-Low, 1 Low) dan **temuan dependensi (28 advisory, 9 paket, termasuk beberapa High)**.
- Hasil test:
  - Suite penuh: **1800 passed, 4 failed, 117 skipped (8733 assertions, 410 detik), exit 2**. Kegagalan bukan regresi keamanan: 3× `BackupOffsiteTest` gagal karena perintah `mysqldump` tidak dapat dijalankan di lingkungan ini; 1× `PermintaanPembelianDaftarTest` gagal pada ambang query N+1 (4 > 3).
  - `AuditKeamananFase2Test` (baru): **4 passed (27 assertions), exit 0** — test mereproduksi 4 temuan (lulus = perilaku rentan terkonfirmasi).
  - `KeamananDasarTest` (sebelumnya): 5 passed / 25 assertions.
  - `composer audit`: **28 advisory, 9 paket, exit 1**. `npm audit --omit=dev`: **0 vulnerability** (10 paket prod).
- Kesimpulan: **BELUM SIAP DEPLOY** sampai temuan F-01–F-05 ditutup/diputuskan dan checklist §8 dieksekusi serta diverifikasi di VPS.

> **Catatan:** Ringkasan di atas adalah kondisi **awal audit** (sebelum perbaikan). Status terkini setelah perbaikan F-01..F-04 + F-06 ada di bagian 2.1.

---

### 2.1 UPDATE SESI LANJUTAN (25 Desember 2026) - PERBAIKAN SUDAH DIIMPLEMENTASIKAN

Ringkasan status setelah sesi lanjutan (belum di-commit; semua di branch `feat/fls280-finishing-v2`):

| Temuan | Status perbaikan | Bukti |
|--------|------------------|-------|
| F-01 (PII catatan) | **SELESAI** | `StickyNoteController` kini memeriksa izin menu pada `cariKonsumen`/`cariPesanan` (403 tanpa izin), menolak penautan `id_konsumen`/`id_transaksi` tanpa izin, menyembunyikan `konsumen`/`telepon`/`wa`/`wa_selesai`/`nota`/`id_*` di `bentuk()` untuk user tanpa izin, dan menyembunyikan `konsumen`/`telepon` pada hasil cari pesanan. Test: `AuditKeamananFase2Test` 6 test catatan (semua lulus) |
| F-02 (`kecualikan_path`) | **SELESAI** | `Izin::pathDikecualikan()` baru (dipakai `bolehPath`), dan `CheckMenuAccess` menegakkannya untuk SEMUA metode sebelum `always_allow`. Test: `test_kecualikan_path_jersey_master_ditegakkan_semua_metode` (Kasir 403 GET/POST/DELETE; role lain tetap bisa - kontrol positif) |
| F-03 (KPI dashboard) | **SELESAI** | `DashboardController::kpiApi` kini memakai `AksesHarga::bolehLihat()` (allowlist izin, bukan blocklist nama) + menolak role dashboard khusus (`Owner`, `Operator Desain`, `Operator Produksi`, `Gudang`). Test: role `Supervisor Uji` dengan `boleh_lihat_harga=0` 403; `Gudang`/`Owner` 403; `Kasir`/`Administrator` 200 |
| F-04 (detail produk) | **SELESAI** | `PenjualanApiController::getDetailProduk` dan `Api\ProdukController::show` (dan `index`) memakai daftar kolom publik eksplisit - tanpa `printing_jam_per_unit`/`curring_jam_per_unit`/kolom biaya. Test: urutan kunci respons persis daftar aman (+ `lebar_roll` di jalur web) |
| **F-06 (BARU)** | **SELESAI** | Halaman `pengaturan-tarif-listrik` (memuat Rp/jam mesin, kWh/jam, nominal overhead) sebelumnya TIDAK ada di `menu_access.khusus_harga` sehingga bisa dibuka role dengan menu 37 tapi `boleh_lihat_harga=0`. Kini ditambahkan ke `khusus_harga` (403 GET & tulis). Test: `test_halaman_tarif_listrik_ditolak_role_tanpa_hak_harga` |
| F-05 (dependensi) | **DITUTUP 26-12-2026** (lihat §2.2) | Saat sesi 25-12 masih 28 advisory; setelah `composer update` → 0 advisory |
| R-01, R-02 | **DITUTUP 26-12-2026** (lihat §2.2) | Lockout API diperbaiki & diuji; backup lulus lokal dengan `mysqldump`, restore drill VPS tetap wajib |

Audit fitur (permintaan owner: "audit total tarif listrik & monitoring cetak, pertimbangkan nonaktifkan bila dampak kecil"):

- **Tarif listrik per divisi: PERTAHANKAN.** Parameter biaya ini dipakai langsung `PenjualanCheckoutService` (hpp_printing/hpp_curring/hpp_overhead per baris nota, `app/Services/PenjualanCheckoutService.php:756-813`), `LaporanController` (Laporan HPP & Margin, `app/Http/Controllers/LaporanController.php:960-1094`), `AnalisisController:167`, `DashboardEksekutifService:34,186`, dan Quotation. Menonaktifkan/diam-diam menghapus halamannya tidak memutus kalkulasi, tetapi membuat HPP listrik/overhead jatuh ke 0 (margin & laporan salah) dan menghilangkan sumber konfigurasi titik meter/overhead pemilik. Tidak ada PII di payload halaman (nama mesin, daya, tarif, nominal overhead). Perbaikan akses: F-06 di atas.
- **Monitoring Cetak: halaman web PERTAHANKAN; agent API TETAP DEFAULT OFF (fail-closed).** Halaman `/monitoring-cetak` read-only untuk menu SPK/produksi `[22,41,42]` (`config/menu_access.php:118`) berisi antrean SPK + status mesin tanpa nominal; `nama_konsumen`/`status_pembayaran` sudah terlihat role yang sama di modul SPK (`app/Services/MonitoringCetakQuery.php:42-60`). Agent API `/api/monitoring-cetak/agent/*` di-gate `MonitoringCetakAgent` (503 saat `monitoring_cetak.enabled=false`, `app/Http/Middleware/MonitoringCetakAgent.php:20-24`), token hanya tersimpan sebagai hash SHA-256 dan dirotasi setiap unduhan bundle (`app/Services/MonitoringAgentBundleService.php:122-151`), retensi event 90 hari via scheduler (`routes/console.php:19`). Bila owner ingin "mematikan": cukup jangan setel `MONITORING_CETAK_AGENT_ENABLED` (sudah default false) dan/atau cabut menu 22/41/42 lewat Hak Akses - tanpa perubahan kode.

Hasil test ulang pasca-perbaikan (DB uji 3307, `phpunit`):

- `AuditKeamananFase2Test` (ditulis ulang menjadi ekspektasi aman): **12 passed (65 assertions)** - lulus.
- Batch regresi terkait: `ChatStickyNoteV2Test`, `MatriksRuteKeamananTest`, `KeamananDasarTest`, `AksesApiHargaTest`, `TemaPremiumTest`, `JerseyInputCepatHargaTest` => **62 passed (301 assertions)**; `ApiPublikTest|ApiRbacTest|MatriksIzinTest|DashboardBaruTest|AuditTarifListrikTest|MonitoringCetakTest|MonitoringCetakRetensiTest|MonitoringAgentBundleTest` => **53 passed (293 assertions)**.
- `ChatStickyNoteV2Test` disesuaikan: helper `user()` kini bisa memberi `role_permissions` menu; 3 test pencarian/sticky diberi menu `[7]`/`[7,61]` agar fitur tetap teruji untuk role berizin.
- Suite penuh ulang (run bersih berurutan, setelah perbaikan): **1812 passed, 1 failed, 3 errors, 117 skipped (8796 assertions), 6:50, exit 2** - lihat bagian 5.1. Tidak ada regresi keamanan; 3 error = `mysqldump` tidak ada di PATH, 1 failure = ambang query N+1 lama.

### 2.2 UPDATE SESI 26 DESEMBER 2026 — PENUTUPAN TEMUAN, ADMINISTRATOR & RINCIAN FINISHING

Semua perubahan masih di working tree branch `feat/fls280-finishing-v2` (belum di-commit/push/merge/deploy):

| Area | Status | Bukti |
|------|--------|-------|
| F-05 (dependensi) | **SELESAI** | `composer update` terkendali untuk 11 paket (patch/minor): Symfony `http-foundation`/`http-kernel`/`routing`/`mailer`/`mime`/`error-handler` → `7.4.27`; `guzzlehttp/guzzle` → `7.19.1`; `league/commonmark` → `2.11.5`; `laravel/pint` → `1.30.7` (dev). `composer audit --no-interaction` → **No security vulnerability advisories found**, exit 0. Sisa 2 paket abandoned (lihat catatan di bawah). Backup `composer.lock` lama tersimpan di temp. |
| R-01 (lockout API) | **SELESAI** | `app/Http/Controllers/Api/AuthController.php:30-93` memakai counter & key cache yang SAMA dengan login web (`login_fail_ip/user`, `login_lock_ip/user`, 10 gagal/15 menit), membalas **429** saat terkunci dan mereset counter saat sukses. Test baru `tests/Feature/ApiTokenLockoutTest.php` (3 test). |
| R-02 (backup) | **TERVERIFIKASI LOKAL** | Dengan `MYSQLDUMP_PATH=C:\xampp\mysql\bin\mysqldump.exe` dan `C:\xampp\mysql\bin` di `PATH`, `BackupTest|BackupOffsiteTest` → **12 tests / 32 assertions PASS**. Restore drill nyata di VPS/staging tetap wajib (NOT TESTED di VPS). |
| N+1 `AppSetting` | **SELESAI** | `app/Models/AppSetting.php:69-70` mengganti 4× `Schema::hasColumn` dengan 1× `Schema::getColumnListing('app_settings')`. `PermintaanPembelianDaftarTest|ChatBerkasTest` → **18 tests / 85 assertions PASS**. |
| Administrator tidak tertutup | **SELESAI** | `resources/views/layouts/app.blade.php:637-646` memakai `Izin::adalahAdmin` dan bypass admin di `$cekAkses` SEBELUM cek menu nonaktif/harga; sidebar memakai `$isAdministrator`; mega menu Tema Premium dilengkapi (`resources/views/layouts/_premium-bar.blade.php`); cek admin diseragamkan ke `Izin::adalahAdmin` (exact `'Administrator'`) di `HanyaAdministrator`, `BrandThemeController`, `PengaturanTopbarController`, `LandingPageBuilderController`, `pengaturan/aplikasi.blade.php`; hint `menu-editor.blade.php` menjelaskan Administrator selalu melihat semua modul. Administrator kini juga boleh menambah item susulan & edit langsung nota operator lain (selaras `NotaEditService`), role lain tetap hanya pembuat nota (`PenjualanController.php:172,1397`, `PenjualanCheckoutService.php:55`, `NotaEditService.php`). Test `TemaPremiumTest` → **11 tests / 57 assertions PASS**; `TambahItemSusulanTest|PenjualanSusulanModeTest|EditNotaConcurrencyTest|NotaKoreksiCetakTest` → **43 tests / 186 assertions PASS**. |
| Rincian finishing semua detail transaksi | **SELESAI** | `app/Services/FinishingItemService.php` (`untukDetail`, `rincian`, `rincianTeks`, `jumlahKeping`) memusatkan detail inputan operator: KEPING_ROLL (`lebar_potong` = lebar keping, `tinggi_potong` = panjang keping, `qty_pakai` = total meter jahit, jumlah keping = `round(qty_pakai / keliling)`), LINEAR_GRID (potong & media), catatan. Ditampilkan di `penjualan/show.blade.php`, `spk/_spk-sheet.blade.php`, `spk/print-lengkap.blade.php`, `laporan/order.blade.php` (tabel layar & cetak), `kasir/form_pembayaran.blade.php` (rincian barang). Controller `PenjualanController::show`, `LaporanController::order` (L276-288), `KasirController::bayarForm` (L286,344) mengirim `$finishingItems`. Test `FinishingRincianTampilanTest` + batch laporan/kasir → **56 tests / 301 assertions PASS**. |

Catatan paket abandoned (bukan advisory keamanan): `dragon-code/contracts 2.25.0` (tanpa rekomendasi pengganti) dan `dragon-code/support 6.17.1` (disarankan `illuminate/support`). Keduanya adalah dependensi transitif `laravel-lang/lang` → `laravel-lang/publisher` → `laravel-lang/locales` → `dragon-code/support` → `dragon-code/contracts`. Rekomendasi: sebelum menghapus/memindahkan `laravel-lang/lang` ke `require-dev`, pastikan seluruh file bahasa di `lang/` sudah terbit dan aplikasi tidak memanggil kelas `DragonCode` saat runtime; ini tidak memblokir deploy karena 0 advisory dan paket hanya untuk publikasi bahasa.

Hasil test final setelah seluruh perubahan (DB uji 3307, berurutan, `MYSQLDUMP_PATH` + PATH diset):

- **Suite penuh: 1949 tests, 8941 assertions, 0 error, 0 failure, 109 skipped, 7:00, exit 0** (`phpunit_full_final.txt`). Skip berasal dari ketergantungan lingkungan (mis. tes eksternal/opsional), bukan kegagalan.
- Batch terverifikasi: `FinishingRincianTampilanTest` + laporan/kasir (56/301), `TambahItemSusulanTest|PenjualanSusulanModeTest|EditNotaConcurrencyTest|NotaKoreksiCetakTest` (43/186), `ApiTokenLockoutTest|ApiRateLimitTest|ApiTokenSecurityTest|ApiPreparationGateTest` (24/108), `BackupTest|BackupOffsiteTest` (12/32), `PermintaanPembelianDaftarTest|ChatBerkasTest` (18/85), `TemaPremiumTest` (11/57), `AuditKeamananFase2Test` (12/65).

## 3. Temuan Terverifikasi

Legenda status: `TERBUKTI (TEST)` = direproduksi otomatis pada DB uji; `TERBUKTI (SOURCE)` = terbukti dari source + dependensi; `BELUM DIVERIFIKASI` = belum bisa diuji di lingkungan ini.

| ID | Severity | Status | Ringkasan |
|----|----------|--------|-----------|
| F-01 | Medium | **DIPERBAIKI (TEST)** | `/catatan/konsumen` & `/catatan/pesanan` membocorkan PII konsumen/nota ke semua akun login tanpa hak menu |
| F-02 | Medium | **DIPERBAIKI (TEST)** | Kebijakan `kecualikan_path` `jersey/master` → `Kasir` hanya ditegakkan pada GET/HEAD; POST/PUT/PATCH/DELETE lolos |
| F-03 | Medium-Low | **DIPERBAIKI (TEST)** | KPI dashboard memakai blocklist nama role (bukan allowlist); role lain mendapat agregat keuangan global |
| F-04 | Low | **DIPERBAIKI (TEST)** | Detail produk API mengembalikan seluruh kolom `produk` tanpa daftar eksplisit, termasuk parameter HPP produksi, ke role tanpa hak harga |
| F-06 | Medium-Low | **DIPERBAIKI (TEST)** | Halaman `pengaturan-tarif-listrik` (Rp/jam mesin, kWh/jam, overhead) tidak termasuk `khusus_harga`, bisa dibuka role tanpa hak lihat harga |
| F-05 | High/Medium | **SELESAI (AUDIT 0 ADVISORY)** | `composer update` patch/minor (Symfony 7.4.27, Guzzle 7.19.1, CommonMark 2.11.5, Pint 1.30.7); `composer audit` 0 advisory; 2 paket abandoned (transitif `laravel-lang/lang`) tercatat untuk ditinjau |
| R-01 | Low/Info | **DIPERBAIKI (TEST)** | `Api\AuthController` kini memakai lockout cache yang sama dengan login web (10 gagal/15 menit per IP+username) dan membalas 429 saat terkunci |
| R-02 | Info | **TERVERIFIKASI LOKAL; VPS NOT TESTED** | `BackupTest|BackupOffsiteTest` 12/32 PASS bila `MYSQLDUMP_PATH` & PATH `mysqldump` diset; restore drill di VPS/staging tetap wajib |

### F-01 — PII konsumen/nota bocor ke semua user login (Medium)

- Lokasi:
  - `routes/web.php:145-168` — route `/catatan/konsumen` dan `/catatan/pesanan` hanya middleware `auth` + `throttle:polling`, tanpa `menu.access`.
  - `app/Http/Controllers/StickyNoteController.php:115-141` (`cariKonsumen`) mengembalikan `id_konsumen`, `nama_konsumen`, `telepon`, `wa` (limit 8, `q` min. 2 karakter).
  - `app/Http/Controllers/StickyNoteController.php:145-166` (`cariPesanan`) mengembalikan `id_transaksi`, `nomor_nota`, `status_nota`, `id_konsumen`, `nama_konsumen`, `telepon`.
- Bukti: `tests/Feature/AuditKeamananFase2Test.php::test_temuan_pencarian_catatan_membocorkan_pii_konsumen_dan_nota_ke_role_tanpa_izin` — role `Operator Produksi Uji` dengan **0 baris** `role_permissions` berhasil mendapatkan nama, telepon, dan nomor nota konsumen lewat kedua endpoint (HTTP 200).
- Dampak: setiap karyawan yang punya akun login (termasuk role produksi/gudang/desainer tanpa menu konsumen atau penjualan) dapat melakukan enumerasi nama/telepon pelanggan dan daftar nota. Sesuai desain catatan pribadi, pencarian hanya boleh untuk pemegang hak menu terkait, atau minimal dibatasi untuk catatan milik sendiri.
- Rekomendasi perbaikan (belum dikerjakan): tambahkan pemeriksaan `Izin::boleh($user, [7], 'view')` (menu Konsumen) untuk `cariKonsumen` dan `Izin::boleh($user, [3, 16], 'view')` (Transaksi/Kasir) untuk `cariPesanan`, atau scope data ke transaksi/konsumen yang boleh diakses role; tambahkan test regresi yang mengharapkan 403 untuk role tanpa hak.
- **PERBAIKAN (selesai, 25-12-2026):** `app/Http/Controllers/StickyNoteController.php` — `bolehCariKonsumen()` (L284, allowlist menu `[7,3,41,16]`) dan `bolehCariPesanan()` (L289, allowlist `[3,41,61,16]`); `cariKonsumen` (L128) & `cariPesanan` (L162) menolak **403** tanpa izin view menu terkait; `pastikanBolehMenautkan()` (L301) menolak 403 penautan `id_konsumen`/`id_transaksi` non-null tanpa izin; `bentuk()` (L247) menyembunyikan `konsumen/telepon/wa/wa_selesai/nota/id_konsumen/id_transaksi` tanpa izin; `cariPesanan` menyembunyikan `konsumen`/`telepon` bila user tak punya izin menu konsumen. Test: `AuditKeamananFase2Test::test_temuan_pencarian_catatan_ditolak_role_tanpa_izin`, `test_pencarian_catatan_dengan_izin_menampilkan_data`, `test_pencarian_pesanan_sembunyikan_konsumen_kosong_kalau_tanpa_izin_konsumen`, `test_store_catatan_dengan_id_konsumen_ditolak_role_tanpa_izin`, `test_bentuk_catatan_menyembunyikan_pii_setelah_izin_dicabut` — semua lulus.

### F-02 — `kecualikan_path` `jersey/master` bocor pada metode tulis (Medium)

- Lokasi:
  - `config/menu_access.php:187-193,266-273` — `jersey/master => [38]` dan `kecualikan_path => ['jersey/master' => ['Kasir']]`.
  - `app/Support/Izin.php:226-245` (`bolehPath`) menegakkan `kecualikan_path` hanya di jalur GET/HEAD.
  - `app/Http/Middleware/CheckMenuAccess.php:51-100` — setelah cek `roles_baca_saja` (baris 43) dan `pathKhususHarga` (baris 62), jalur non-safe langsung memanggil `Izin::boleh($user, $rules[$matchedPrefix], $aksi)` (baris 98) **tanpa** loop `kecualikan_path`.
- Bukti: `tests/Feature/AuditKeamananFase2Test.php::test_temuan_kecualikan_path_jersey_master_hanya_ditegakkan_pada_get`:
  - role `Kasir` + `role_permissions` menu 38 (view/add/edit/delete): `GET /jersey/master` → 403 (benar);
  - `POST /jersey/master/categories` → 200 dan baris `jersey_categories` benar-benar tertulis;
  - `DELETE /jersey/master/entity/categories/{id}` → 200 dan baris terhapus.
- Dampak: kebijakan owner "Data Master Jersey bukan ranah Kasir" dapat dilewati sepenuhnya oleh role Kasir (atau role lain yang kelak masuk `kecualikan_path`) untuk semua mutasi: tambah/ubah/hapus tipe produk, ukuran, bahan, desainer, tier harga, dll.
- Rekomendasi perbaikan (belum dikerjakan): pindahkan/duplikasi pemeriksaan `kecualikan_path` ke `CheckMenuAccess` sebelum cabang GET/non-GET (berlaku semua metode), atau panggil helper `Izin::terkecualikanPath()` di jalur non-safe; tambahkan test regresi yang mengharapkan 403 untuk POST/PUT/PATCH/DELETE.
- **PERBAIKAN (selesai, 25-12-2026):** `app/Support/Izin.php:217` — helper `Izin::pathDikecualikan(?User, string $path)` (loop `menu_access.kecualikan_path`), dipakai `Izin::bolehPath` (L263) dan `app/Http/Middleware/CheckMenuAccess.php:35` untuk **semua metode** setelah cek Administrator, sebelum `always_allow` (403). Test: `AuditKeamananFase2Test::test_kecualikan_path_jersey_master_ditegakkan_semua_metode` (Kasir 403 GET/POST/DELETE + kontrol positif role berizin) — lulus.

### F-03 — KPI dashboard fail-open untuk role di luar blocklist (Medium-Low)

- Lokasi:
  - `routes/web.php:184` + `config/menu_access.php` (`always_allow` berisi `dashboard`) → `/dashboard/api/kpi` lolos middleware untuk semua akun login.
  - `app/Http/Controllers/DashboardController.php:53-112` (`kpiApi`); hanya memblokir `['Operator Desain', 'Operator Produksi', 'Gudang']` (baris 60) dan mengembalikan agregat global `piutang`, `nilai_order_hari_ini`, `kas_masuk_hari_ini`, dll. (baris 68-102).
- Bukti: `tests/Feature/AuditKeamananFase2Test.php::test_temuan_kpi_dashboard_membocorkan_agregat_keuangan_ke_role_di_luar_blocklist` — role baru `Supervisor Uji` (tanpa izin menu laporan/keuangan) memperoleh HTTP 200 dan `nilai_order_hari_ini = 123456` dari nota sintetis.
- Dampak: daftar blocklist membuat role baru/khusus (mis. supervisor, owner tanpa menu 60, role kustom) otomatis mendapat ringkasan keuangan global. Ini kebalikan dari prinsip least privilege.
- Rekomendasi (belum dikerjakan): ganti blocklist dengan allowlist eksplisit (mis. Administrator, Kasir, dan role yang memiliki menu laporan terkait), atau turunkan endpoint `/dashboard/api/kpi` ke cek `Izin::boleh(...)` / `AksesHarga::bolehLihat()`; role tanpa hak harga/laporan → 403.
- **PERBAIKAN (selesai, 25-12-2026):** `app/Http/Controllers/DashboardController.php:53-70` — `kpiApi` menolak **403** bila `!AksesHarga::bolehLihat($user)` (Administrator otomatis lolos) ATAU nama role di `['Owner','Operator Desain','Operator Produksi','Gudang']` (L62, L66). Test: `test_kpi_dashboard_ditolak_role_tanpa_hak_harga`, `test_kpi_dashboard_ditolak_role_khusus_dashboard`, `test_kpi_dashboard_dengan_hak_harga_dapat_dibaca` — lulus.

### F-04 — Detail produk mengembalikan seluruh kolom `produk` termasuk parameter HPP (Low)

- Lokasi:
  - `app/Http/Controllers/Api/PenjualanApiController.php:12-30` (`getDetailProduk`): `DB::table('produk')->where('id_produk', $id)->first()` lalu `(array) $produk`.
  - `app/Http/Controllers/Api/ProdukController.php:30-42` (`show`): `DB::table('produk')->where(...)->first()` dikembalikan utuh.
  - `app/Http/Controllers/Api/TransaksiController.php:95` juga membaca baris produk utuh untuk perhitungan internal.
  - Route `GET /api/penjualan/produk/{id}` dipetakan ke menu `[3, 41]` (`config/menu_access.php:53-58`).
- Bukti: `tests/Feature/AuditKeamananFase2Test.php::test_temuan_detail_produk_mengembalikan_kolom_internal_ke_role_tanpa_hak_harga` — role dengan menu 41 dan `boleh_lihat_harga = 0` menerima `printing_jam_per_unit` dan `curring_jam_per_unit` (parameter waktu/HPP produksi) beserta seluruh kolom master lain.
- Dampak: pada skema saat ini belum ada kolom harga rupiah di `produk`, jadi dampaknya terbatas pada parameter proses/HPP internal. Namun pola "select seluruh kolom" ini akan langsung membocorkan kolom biaya/harga bila nanti ditambahkan ke tabel `produk`. Untuk role yang memang tidak boleh melihat harga, sebaiknya response dibatasi ke field yang dibutuhkan form (id, nama, metode_hitung, min_order, status, dll.).
- Rekomendasi (belum dikerjakan): gunakan `select([...])` eksplisit di kedua endpoint API; kecualikan `printing_jam_per_unit`/`curring_jam_per_unit` dari response non-harga. Untuk `Api\ProdukController`, periksa juga `api.rbac` mapping-nya (tergantung token/role).
- **PERBAIKAN (selesai, 25-12-2026):** `app/Http/Controllers/Api/PenjualanApiController.php:24-31` (`KOLOM_PUBLIK` + `select`) dan `app/Http/Controllers/Api/ProdukController.php` (`index` & `show`) memakai daftar kolom eksplisit: `id_produk, nama_produk, id_mesin, metode_hitung, min_order, keterangan, status, barcode, min_panjang, min_lebar, min_luas_total, kelompok_minimum, spk_lengkap, created_at, updated_at` (tanpa `printing_jam_per_unit`/`curring_jam_per_unit`); jalur web menambah `lebar_roll`. Test: `test_detail_produk_web_api_tidak_membalik_kolom_internal`, `test_detail_produk_api_publik_tidak_membalik_kolom_internal` — lulus.

### F-06 — Halaman tarif listrik dapat dibuka role tanpa hak lihat harga (Medium-Low)

- Lokasi: `app/Http/Controllers/TarifListrikDivisiController.php` + `routes/web.php:987-1035` (prefix `pengaturan-tarif-listrik`, mapping menu `[37]` di `config/menu_access.php:88`). Sebelum perbaikan, path ini TIDAK ada di `config/menu_access.php` `khusus_harga` (L217-230), sehingga role dengan menu 37 dan `boleh_lihat_harga = 0` tetap dapat membuka halaman dan melihat tarif Rp/jam mesin, kWh/jam, serta nominal overhead bulanan (angka biaya internal).
- Bukti: `tests/Feature/AuditKeamananFase2Test.php::test_halaman_tarif_listrik_ditolak_role_tanpa_hak_harga` — role `Pengaturan Uji` (menu 37, `boleh_lihat_harga=0`) mendapat 403 untuk `GET /pengaturan-tarif-listrik` dan `POST /pengaturan-tarif-listrik/titik/tambah` setelah path ditambahkan ke `khusus_harga` (`config/menu_access.php:224`). Administrator tetap dapat mengakses (hak harga otomatis).
- Dampak sebelum perbaikan: kebocoran parameter biaya/HPP ke role pengaturan tanpa hak harga. Perbaikan: tambah `'pengaturan-tarif-listrik'` ke `menu_access.khusus_harga` — otomatis menutup semua sub-route GET & tulis lewat `AksesHarga::pathKhususHarga` (`app/Support/AksesHarga.php:85-94`).

### F-05 — Dependensi rentan (High/Medium)

- Perintah: `composer audit --no-interaction` → exit 1, "Found 28 security vulnerability advisories affecting 9 packages"; 2 paket abandoned (`dragon-code/contracts`, `dragon-code/support`).
- Versi terpasang (dari `composer show`): `laravel/framework v12.77.0`, `symfony/* v7.4.26`, `guzzlehttp/guzzle 7.18.0`, `league/commonmark 2.10.12`, `laravel/pint v1.30.4`.
- Ringkasan advisory (detail lengkap di `C:\Users\User\AppData\Local\Temp\opencode\composer_audit.txt`, tidak di-commit):
  - High: `symfony/http-foundation` (PKSA-8c2p-bf47-97n3, PKSA-zpmq-mjc2-6kzv, PKSA-pvfq-js7f-y1vd), `symfony/http-kernel` (PKSA-496j-r5k5-v5rj), `symfony/mime` (PKSA-1ppf-wnsj-s4hr, PKSA-97vq-1md9-z7p4, PKSA-yccg-mxty-vx8r), `guzzlehttp/guzzle` (PKSA-m2sm-vwsc-j9wy — GHSA-jxpx-53gf-mvvw, proxy header CLI).
  - Medium/Low: beberapa advisory `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/mailer`, `symfony/error-handler`, `league/commonmark`, `laravel/pint` (dev-only).
  - Patch tersedia pada rilis lebih baru (mis. Symfony 7.4.27, Guzzle 7.19.1, CommonMark 2.11.1); package `laravel/pint` adalah dev dependency (tidak ikut produksi bila `--no-dev`), tetapi runtime Symfony/Guzzle/CommonMark ikut terpasang.
- Dampak: advisory runtime mencakup penanganan request multipart, header proxy dipercaya, penanganan URL/query, cache, dan DoS memori pada MIME/CommonMark. Sebagian mungkin butuh kondisi tertentu, tetapi ini dependensi inti yang menangani request HTTP publik.
- Rekomendasi: jadwalkan update dependensi di branch terpisah (`composer update` dengan constraint yang kompatibel Laravel 12), jalankan ulang suite penuh + `composer audit` sampai 0 advisory runtime, baru deploy. Jangan `composer update` langsung di server produksi.
- **PERBAIKAN (selesai, 26-12-2026):** `composer update guzzlehttp/guzzle league/commonmark laravel/pint symfony/error-handler symfony/http-foundation symfony/http-kernel symfony/mailer symfony/mime symfony/routing --with-dependencies` (11 paket) → `composer audit --no-interaction` **0 advisory**, exit 0. Versi: Symfony `http-foundation`/`http-kernel`/`routing`/`mailer`/`mime`/`error-handler` `7.4.27`, `guzzlehttp/guzzle` `7.19.1`, `league/commonmark` `2.11.5`, `laravel/pint` `1.30.7`; `laravel/framework` tetap `12.77.0`. Sisa 2 paket abandoned (`dragon-code/contracts`, `dragon-code/support`) dari rantai `laravel-lang/lang` → `publisher` → `locales` → `support`; bukan advisory keamanan, rekomendasi ditinjau sebelum deploy (lihat §2.2).

### R-01 — Endpoint token API tanpa CAPTCHA/lockout (Low/Info, DIPERBAIKI)

- `routes/api.php:30` + `app/Providers/AppServiceProvider.php:88` — `POST /api/auth/token` di-throttle `api-token` 5/menit per username+IP; sebelumnya tidak ada akumulasi lockout seperti login web (`AuthController::login`).
- Dampak terbatas: 5 percobaan/menit per kombinasi username+IP; tetapi serangan terdistribusi multi-IP ke satu username tidak terkunci di API (berbeda dari lockout web 10 gagal/15 menit). Rekomendasi: samakan lockout/counter per username dengan jalur web atau aktifkan proteksi proxy/WAF saat API publik diaktifkan. Status: **BELUM DIVERIFIKASI** dampak aktual di produksi (flag `ORION_PUBLIC_API_ENABLED` default false).
- **PERBAIKAN (selesai, 26-12-2026):** `app/Http/Controllers/Api/AuthController.php:30-93` memakai key cache yang sama dengan login web (`login_lock_ip`, `login_lock_user`, `login_fail_ip`, `login_fail_user`; ambang 10 gagal / 15 menit), membalas **429** saat terkunci, dan mereset counter saat login sukses. CAPTCHA tetap khusus form web (API stateless). Test baru `tests/Feature/ApiTokenLockoutTest.php` (3 test: lockout setelah 10 gagal → 429 termasuk password benar selama terkunci, counter reset setelah sukses, isolasi username/IP); batch `ApiTokenLockoutTest|ApiRateLimitTest|ApiTokenSecurityTest|ApiPreparationGateTest` → **24 tests / 108 assertions PASS**.

### R-02 — Backup belum terverifikasi di lingkungan ini (Info, TERVERIFIKASI LOKAL; VPS NOT TESTED)

- Sebelumnya `BackupOffsiteTest` 3 test gagal karena `ProcessFailedException`: perintah `mysqldump --host=127.0.0.1 --port=3307 ...` gagal di lingkungan ini (tidak ada `mysqldump`/tidak cocok). `BackupTest` juga di-skip dengan alasan `mysqldump tidak tersedia di PATH`.
- Artinya jalur backup nyata (dump, enkripsi, retensi, offsite) **NOT TESTED** pada audit ini. Wajib diuji di VPS/staging sebelum produksi, termasuk restore drill.
- **VERIFIKASI LOKAL (26-12-2026):** biner `C:\xampp\mysql\bin\mysqldump.exe` tersedia. Dengan `$env:MYSQLDUMP_PATH='C:\xampp\mysql\bin\mysqldump.exe'` dan `C:\xampp\mysql\bin` di `PATH`, `BackupTest|BackupOffsiteTest` → **12 tests / 32 assertions PASS** (`phpunit_backup_test.txt`). Jalur dump/verifikasi/offsite berfungsi di lokal; restore drill nyata di VPS/staging tetap **NOT TESTED** dan wajib dijalankan sebelum GO (lihat `docs/deploy/HOSTINGER.md`).

---

## 4. Kontrol yang Terverifikasi Baik (PASS)

| Kontrol | Bukti |
|----------|-------|
| Login web: CAPTCHA setelah 3 gagal, lockout 10 gagal/15 menit per IP & username, pesan tidak membocorkan password, `session()->regenerate()`, `url.intended` dibuang | `app/Http/Controllers/AuthController.php` (`login`, `naikkanLockout`); test suite `AuthTest`, `AlurKeamananTest`, `LandingPageLoginRouteAuditTest` lulus |
| Token API: CSPRNG 32 byte, SHA-256 hash, rotasi atomik `lockForUpdate`, kedaluwarsa eksplisit, token nonaktif/kedaluwarsa ditolak | `app/Services/ApiTokenService.php`; `ApiTokenSecurityTest`, `ApiPreparationGateTest`, `ApiRbacTest` lulus |
| API publik default OFF + fail-closed | `config/orion_api.php` (`ORION_PUBLIC_API_ENABLED=false`, `ORION_API_CHECKOUT_ENABLED=false`); `ApiPreparationGate`; test `ApiPreparationGateTest` lulus |
| RBAC rute fail-closed & mapping menu | `CheckMenuAccess`, `config/menu_access.php`; test `AksesHargaRoleTest`, `AksesLengkapDanQrTest`, `AksesApiHargaTest` lulus |
| Manajemen akses/user anti-eskalasi: non-admin tidak boleh mengelola role/akun Administrator, role sendiri, atau role dengan hak melebihi dirinya; `boleh_lihat_harga`/`boleh_input_biaya_desain` via akses admin | `app/Support/Izin.php` (`bolehKelolaRole`, `bolehBerikanRole`, `bolehKelolaUser`, `tercakup`), `AksesController`, `UserController`; test `PenaikanHakAksesTest` lulus |
| Halaman admin-only: `setting-akses`, `menu-editor`, tema, topbar, pengaturan desainer, `backup/jalankan` | `routes/web.php` + `hanya.admin`; `HanyaAdministrator` |
| Upload: validasi `image|mimes`, deteksi MIME asli, ekstensi nama acak; berkas desain lewat `BerkasAman`/`BerkasDesain`; chat lewat `ChatBerkas`; foto profil `image|mimes`; setting/logo/QRIS `image|mimes` | Audit source controller terkait; test `BerkasAmanTest`, `BerkasPrivatTest`, `LandingPageBuilderMediaTest`, `PengaturanQrisUploadTest` lulus |
| Berkas privat & storage | `public/.htaccess` memblok eksekusi PHP & menyembunyikan folder privat di `/storage`; route `/storage/{folder}/{path}` mewajibkan signed URL + auth; disk `local` `serve=true` memakai signed URL; `BerkasPrivatController` memeriksa hak; `BerkasPrivatTest` lulus |
| XSS output | Seluruh `{!! !!}` di-inventarisasi; teks dinamis disaring `HtmlBersih::bersihkan()` (daftar putih tag/atribut + URL whitelist), `nl2br(e())`, angka `number_format`; tidak ditemukan XSS langsung |
| Header keamanan | `HeaderKeamanan`: X-Content-Type-Options nosniff, X-Frame-Options SAMEORIGIN, Referrer-Policy, Permissions-Policy, CSP (masih `unsafe-inline`/`unsafe-eval` karena 93 script inline & 416 atribut `on*`), HSTS hanya HTTPS; `KeamananDasarTest` lulus |
| Route publik terbatas | Hanya `/`, `/login`, `/masuk`, `/baca/{slug}`, `/lacak-nota` (throttle 20/menit GET, 10/menit POST, wajib nomor nota + 8 digit terakhir HP), `/landing-page`, manifest/sw, `/up`, storage signed, token API |
| `.env`/backup/dump tidak ter-track | `git ls-files` (FASE 1) hanya `.env.example`, `.env.production.example`, tools backup; `.gitignore` memuat `.env`, `.env.backup`, `.env.production` |
| Login rate limit & polling | `AppServiceProvider` `throttle:login` 5/menit, `polling` 120/menit; `KeamananDasarTest` lulus |

---

## 5. Hasil Test (Detail)

### 5.1 Suite penuh (`php artisan test --colors=never`)

- Lingkungan: DB uji 3307 `percetakan_erp_v2maint_testing`; suite menjalankan `RefreshDatabase` untuk sebagian test.
- **Run bersih pasca-perbaikan F-01..F-04 + F-06 (26-12-2026, berurutan tanpa proses DB lain):** **Tests: 1933, Assertions: 8796, Errors: 3, Failures: 1, Skipped: 117, 6:50, exit 2** → **1812 passed**. Log: `C:\Users\User\AppData\Local\Temp\opencode\phpunit_full3.txt` (tidak di-commit).
  - 3 error: `BackupOffsiteTest` (3 test) — `'mysqldump' is not recognized as an internal or external command` (alasan lingkungan; jalur backup **NOT TESTED**).
  - 1 failure: `PermintaanPembelianDaftarTest::daftar_tidak_menjalankan_query_per_baris` — query skema `information_schema.columns` untuk `app_settings` ke-4 (ambang 3); bukan temuan keamanan, perlu ditindaklanjuti tim performa/test.
  - 117 skipped umumnya karena ketergantungan lingkungan (`mysqldump` tidak ada di PATH, dsb.).
  - Catatan: run `phpunit_full2.txt` (1932 test, 952 error) **tidak valid** — migrasi DB uji tertabrak batch test lain yang berjalan paralel; diabaikan.
- **Run final setelah SEMUA perbaikan (26-12-2026, berurutan, `MYSQLDUMP_PATH=C:\xampp\mysql\bin\mysqldump.exe` + PATH `C:\xampp\mysql\bin`):** **Tests: 1949, Assertions: 8941, Errors: 0, Failures: 0, Skipped: 109, 7:00, exit 0** (`phpunit_full_final.txt`). Tidak ada error/failure; 109 skipped adalah ketergantungan lingkungan/opsional.
  - `BackupOffsiteTest` & `BackupTest` lulus (12/32) setelah PATH `mysqldump` diatur.
  - `PermintaanPembelianDaftarTest` lulus setelah optimasi query `AppSetting` (`Schema::getColumnListing`).
- Run pra-perbaikan (25-12-2026): 1800 passed, 4 failed, 117 skipped (8733 assertions), 410s, exit 2 (4 failure = 3 `BackupOffsiteTest` + 1 `PermintaanPembelianDaftarTest`). Log: `full_suite_audit.log`.

### 5.2 Test keamanan (`AuditKeamananFase2Test`) - pasca perbaikan

- File: `tests/Feature/AuditKeamananFase2Test.php` (ditulis ulang pada sesi lanjutan 25-12-2026).
- Isi sekarang: **ekspektasi aman** (bukan lagi reproduksi celah): 12 test / 65 assertions,
  mencakup F-01 (403 pencarian catatan, data tetap tampil untuk role berizin, penautan id ditolak,
  PII hilang setelah izin dicabut), F-02 (403 semua metode + kontrol positif role lain),
  F-03 (403 tanpa hak harga & role khusus; 200 Kasir/Administrator), F-04 (daftar kolom persis),
  dan F-06 (403 tarif listrik tanpa hak harga).
- Hasil run (DB uji 3307, 26-12-2026): **12 passed (65 assertions), exit 0**; bersama `AuditTarifListrikTest`: 18 passed (99 assertions).
- `ChatStickyNoteV2Test` disesuaikan pada 3 test (helper `user()` menerima daftar menu) - tetap
  memvalidasi fitur untuk role berizin, bukan membuka celah.
### 5.3 Dependensi

- `composer audit --no-interaction` (setelah update 26-12-2026): **0 security vulnerability advisories**, exit 0; 2 paket abandoned (`dragon-code/contracts`, `dragon-code/support`, transitif `laravel-lang/lang`) — ditinjau/direkomendasikan di §2.2.
- `npm audit --omit=dev --json`: **0 vulnerability** (metadata: prod 10, dev 166, optional 82, peer 1, total 176), exit 0.

---

## 6. Cakupan yang Belum Sepenuhnya Diaudit / `BELUM DIVERIFIKASI`

Audit source difokuskan pada jalur kritis; item berikut belum ditelaah baris-per-baris dan tidak boleh dianggap lulus:

1. Seluruh controller transaksi besar (`PenjualanController` 2104 baris, `KasirController` 2032 baris, `JerseyOrderController` 1947 baris, `PembelianBahanController`, `JerseyFinanceController`, `LaporanController`, `QuotationController`, `SpkController`, `ProduksiController`, `CollectingController`, `Waste*`) — pengecekan difokuskan pada RBAC route/middleware & upload; IDOR antar-nota/milik kasir, otorisasi baris per baris, dan logika bisnis negatif belum diuji menyeluruh.
2. Variabel Blade builder `$lpFAtributAsli`/`$publikBrandVars` dan seluruh `{!! !!}` non-teks (CSS/atribut internal) belum diverifikasi manual satu per satu; hanya pola sanitizer yang diaudit.
3. Konfigurasi produksi aktual yang tidak boleh dibaca: `APP_DEBUG`, `APP_ENV`, `APP_KEY`, `SESSION_SECURE_COOKIE`, `TRUSTED_PROXIES`, flag `ORION_PUBLIC_API_ENABLED`, `ORION_API_CHECKOUT_ENABLED`, `MONITORING_CETAK_AGENT_ENABLED`, `LANDING_PAGE_BUILDER_ENABLED`, `role_permissions`/`users` produksi.
4. Tingkat `AksesHarga`/`Izin` pada data produksi (role mana punya menu apa) tidak diverifikasi; temuan F-01–F-04 diuji dengan role sintetis sesuai konfigurasi kode.
5. Header CSP masih mengizinkan `unsafe-inline`/`unsafe-eval` (konsekuensi 93 script inline & 416 handler inline di 174 Blade) — risiko XSS meningkat bila ada input tak tersanitasi; sanitizer `HtmlBersih` membantu, tetapi CSP belum ketat.
6. Kesiapan server VPS: konfigurasi nginx/fastcgi, TLS, PHP-FPM, permission, fail2ban/WAF, rotasi log, dan ukuran unggahan tidak dapat diverifikasi dari repo.
7. Backup/restore nyata sudah terverifikasi lokal (dump/verifikasi/offsite, 12 test PASS) tetapi **restore drill di VPS/staging belum dijalankan** (R-02).
8. Audit `MenuEditorController`, `BrandThemeController`, `PengaturanTopbarController`, `DesainerKomisiController`, `Jurnal*`/`AkuntansiController`, `ApprovalController`, `AuditOwnerController`, `AuditLogController` lengkap, `LogAplikasiController` lengkap — baru sebagian/permukaan; belum ditemukan celah baru dari pembacaan awal. (`MonitoringCetak*` & tarif listrik sudah ditelaah pada sesi lanjutan, lihat 2.1.)
9. Polyglot/upload bypass lanjutan (mis. gambar valid yang menyisipkan payload di metadata) belum diuji fuzzing; kontrol utama sudah memeriksa MIME finfo + `getimagesize`/`BerkasAman`.
10. CSRF/rate limit pada endpoint AJAX spesifik di luar yang tercakup test suite belum diuji manual satu per satu.

---

## 7. Keputusan Deploy

**SIAP DEPLOY DARI SISI KODE & SUITE LOKAL (PASS) — MENUNGGU REVIEW/COMMIT OWNER DAN VERIFIKASI VPS/STAGING.**

Status temuan setelah sesi perbaikan (26-12-2026): F-01, F-02, F-03, F-04, F-05, F-06, R-01 **sudah diperbaiki di working tree** (belum di-commit) dan diuji; R-02 terverifikasi lokal (12 test PASS) dengan kewajiban restore drill di VPS; optimasi `AppSetting`, perbaikan akses Administrator, dan perluasan rincian finishing selesai diuji. Suite penuh final: **1949 tests / 8941 assertions / 0 error / 0 failure / 109 skipped, exit 0**; `composer audit`: **0 advisory**.

Alasan belum boleh langsung deploy (bukan bloker kode):

1. Semua perubahan masih di working tree: perlu review owner, commit/push ke branch rilis, dan CI/head yang sesuai.
2. Konfigurasi produksi (debug=false, HTTPS/cookie, APP_KEY, flag API/checkout/monitoring, `role_permissions`) belum dapat diverifikasi dari repo — wajib dicek operator di VPS.
3. Restore drill nyata backup/offsite di VPS/staging (R-02) belum dijalankan; biner `mysqldump` harus tersedia di PATH/cron user PHP.
4. Checklist §8 / `docs/deploy/HOSTINGER.md` bagian 9 harus dieksekusi dan didokumentasikan sebelum GO.

Syarat minimal sebelum deploy (urutan disarankan):

1. ~~Perbaiki F-01–F-04~~ **SELESAI** (+ F-06), `AuditKeamananFase2Test` sudah menjadi ekspektasi aman (12 test).
2. ~~Perbarui dependensi rentan (F-05)~~ **SELESAI** — `composer audit` 0 advisory; tinjau 2 paket abandoned transitif sesuai §2.2 bila ingin bersih total.
3. Verifikasi backup/restore di staging/VPS (R-02) termasuk enkripsi & offsite.
4. Jalankan checklist deploy §8 / `docs/deploy/HOSTINGER.md` bagian 9 di VPS/staging dan verifikasi hasilnya.
5. Re-run suite di lingkungan final; dokumentasikan hasil dan persetujuan owner/operator sebelum deployment.

---

## 8. Checklist Deploy VPS

### 8.1 Aplikasi & Environment

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` unik (jangan salin `.env` dev/lokal), `APP_URL=https://domain`.
- [ ] `SESSION_SECURE_COOKIE=true` (default `true` bila `APP_ENV=production`), `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` (atau `strict` bila tidak mengganggu), `SESSION_DRIVER=database` (atau redis) bukan `array`/`file` sembarangan; `SESSION_ENCRYPT=true` dipertimbangkan.
- [ ] Flag default OFF sesuai keputusan: `ORION_PUBLIC_API_ENABLED=false`, `ORION_API_CHECKOUT_ENABLED=false`, `MONITORING_CETAK_AGENT_ENABLED=false`; aktifkan hanya atas persetujuan owner + uji terbatas. `LANDING_PAGE_BUILDER_ENABLED` sesuai keputusan.
- [ ] `APP_TIMEZONE`, `APP_LOCALE=id` sesuai kebutuhan; `LOG_LEVEL=warning/error` (hindari debug di produksi).
- [ ] `TRUSTED_PROXIES`/`TrustProxies` diatur benar bila di belakang reverse proxy (jangan percaya `X-Forwarded-*` mentah).
- [ ] Jalankan `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build` (atau artefak build), `php artisan config:cache route:cache view:cache` sesuai SOP; pastikan cache config tidak memuat nilai dev.
- [ ] Pastikan migrasi database dijalankan terkendali (backup dulu) dan semua tabel/kolom baru ada.

### 8.2 Database & Kredensial

- [ ] MySQL/MariaDB mendengarkan hanya localhost/private network; port 3306 tidak terbuka ke publik (firewall).
- [ ] User database aplikasi berhak minimum (SELECT/INSERT/UPDATE/DELETE + DDL terkendali saat migrasi), bukan `root`; password kuat; `.env` permission `600` milik user aplikasi.
- [ ] Backup otomatis harian + binlog/PITR, file backup terenkripsi, disimpan di luar webroot, salinan offsite terpisah; uji restore secara berkala.
- [ ] Pastikan database produksi (`oriondb` atau nama lain) tidak tercampur dengan DB testing; test suite memakai DB terpisah.

### 8.3 Web Server (nginx/Apache) & PHP

- [ ] Hanya `public/` yang menjadi document root; path aplikasi lain (`app`, `config`, `.env`, `storage`, `database`, `vendor`, dll.) tidak dapat diakses.
- [ ] Replikasi aturan `public/.htaccess` ke nginx:
  - tolak akses `/.env`, file tersembunyi (kecuali `.well-known`), `*.sql`, `*.log`, `*.bak`, `*.md`, `composer.*`, `*.lock`, `phpunit.xml`, dll.;
  - blok eksekusi PHP/PHTML/PHAR di `/storage/*`;
  - blok akses langsung ke folder upload privat di `/storage` (`order_thumbnails`, `jersey_thumbnails`, `jersey_bukti_bayar`, `kas_kecil_bukti`, `bukti_serah_terima`, `berkas_order`, `profil`) melalui rewrite ke `index.php`/tolak — sesuaikan dengan aturan `.htaccess:16-22`;
  - nonaktifkan directory listing; `try_files`/rewrite ke `index.php`; batasi ukuran body upload sesuai `upload_max_filesize`/`post_max_size` dan `client_max_body_size`.
- [ ] PHP produksi: `display_errors=Off`, `log_errors=On`, `expose_php=Off`, `allow_url_fopen` sesuai kebutuhan, disable functions berbahaya yang tidak dipakai (`exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen` — cek `backup`/`MonitoringCetak` apakah butuh proses eksternal; `BackupService` dan command monitoring memakai Process/shell_exec jadi sesuaikan), OPcache aktif, timezone benar.
- [ ] HTTPS wajib: sertifikat valid, redirect HTTP→HTTPS, HSTS (aktif setelah yakin HTTPS stabil); TLS 1.2+.
- [ ] `storage/` dan `bootstrap/cache/` writable oleh user PHP-FPM; `storage/app/public` → symlink `public/storage` benar; `public/build` ada.
- [ ] Log akses/error rotasi (logrotate), `storage/logs` tidak dapat diakses publik; monitoring disk/uptime.

### 8.4 Keamanan Operasional

- [ ] Ganti semua password default/rekaman; akun Administrator produksi kuat & MFA bila tersedia (atau batasi IP admin melalui firewall/VPN).
- [ ] Hapus/putus akses akun mantan karyawan (nonaktifkan); tinjau ulang `role_permissions` produksi sesuai least privilege (terutama `kecualikan_path` Kasir, menu 38, dan role kustom).
- [ ] Rate limit di aplikasi aktif (`throttle:login`, `api-token`, dsb.) dan pertimbangkan rate limit/fail2ban di reverse proxy untuk `/login`, `/api/auth/token`, `/lacak-nota`.
- [ ] Bila API publik diaktifkan: uji lockout `POST /api/auth/token` (10 gagal → 429 selama 15 menit, sukses mereset counter) dan pastikan `ApiTokenLockoutTest` lulus di head rilis.
- [ ] Verifikasi rincian finishing tampil di detail nota, SPK, Laporan Order, dan Form Pembayaran Kasir (KEPING_ROLL: ukuran keping, jumlah keping, meter jahit; LINEAR_GRID: potong & media).
- [ ] Backup & monitoring terpasang; uji restore; dokumentasikan kontak darurat dan prosedur rollback (rilis sebelumnya + backup DB).
- [ ] Nonaktifkan endpoint debug/telescope/pulse bila ada (`TELESCOPE_ENABLED=false`, `PULSE_ENABLED=false`), pastikan `APP_DEBUG=false`.
- [ ] Pastikan `composer audit` terbaru 0 advisory runtime; tidak ada secret di repo/commit/log; `.env` tidak ter-commit.
- [ ] Setelah deploy: smoke test `GET /up`, login, logout, buka dashboard tiap role, uji 403 untuk role tanpa hak, cek header keamanan & cookie (Secure/HttpOnly/SameSite), cek `composer audit`, cek backup berjalan, pantau log error 24 jam pertama.

---

## 9. File & Artefak Audit

| File | Status | Keterangan |
|------|--------|------------|
| `docs/audit/inventory.md` | untracked (FASE 1) | Inventaris route/view/Blade |
| `docs/audit/report.md` | untracked (dokumen ini) | Laporan FASE 2 (diperbarui pasca perbaikan) |
| `docs/deploy/HOSTINGER.md` | untracked (baru) | Panduan deploy Hostinger (VPS + batasan shared hosting + checklist) |
| `tests/Feature/AuditKeamananFase2Test.php` | untracked (baru) | 12 test ekspektasi aman (F-01..F-04, F-06) |
| `tests/Feature/ApiTokenLockoutTest.php` | untracked (baru) | 3 test lockout API (R-01) |
| `tests/Feature/FinishingRincianTampilanTest.php` | untracked (baru) | Test tampilan rincian finishing (nota, SPK, laporan order, form pembayaran kasir) |
| `app/Http/Controllers/StickyNoteController.php` | modified | Perbaikan F-01 |
| `app/Support/Izin.php` | modified | Perbaikan F-02 (`pathDikecualikan`) |
| `app/Http/Middleware/CheckMenuAccess.php` | modified | Perbaikan F-02 (semua metode) |
| `app/Http/Controllers/DashboardController.php` | modified | Perbaikan F-03 (`kpiApi`) |
| `app/Http/Controllers/Api/PenjualanApiController.php` | modified | Perbaikan F-04 (`getDetailProduk`) |
| `app/Http/Controllers/Api/ProdukController.php` | modified | Perbaikan F-04 (`index`/`show`) |
| `config/menu_access.php` | modified | Perbaikan F-06 (`khusus_harga` + tarif listrik) |
| `app/Http/Controllers/Api/AuthController.php` | modified | Perbaikan R-01 (lockout API 429) |
| `composer.lock` | modified | Perbaikan F-05 (11 paket update, 0 advisory) |
| `app/Models/AppSetting.php` | modified | Optimasi query kolom `app_settings` (1× `getColumnListing`) |
| `app/Http/Controllers/LaporanController.php`, `resources/views/laporan/order.blade.php` | modified | Rincian finishing di Laporan Order (layar & cetak) |
| `app/Http/Controllers/Kasir/KasirController.php`, `resources/views/kasir/form_pembayaran.blade.php` | modified | Rincian finishing di Form Pembayaran Kasir |
| `app/Services/FinishingItemService.php`, `resources/views/penjualan/show.blade.php`, `resources/views/spk/_spk-sheet.blade.php`, `resources/views/spk/print-lengkap.blade.php` | modified | Rincian finishing KEPING_ROLL/LINEAR_GRID di detail nota & SPK |
| `resources/views/layouts/app.blade.php`, `resources/views/layouts/_premium-bar.blade.php`, `resources/views/pengaturan/aplikasi.blade.php`, `resources/views/pengaturan/menu-editor.blade.php`, `app/Http/Middleware/HanyaAdministrator.php`, `app/Http/Controllers/BrandThemeController.php`, `app/Http/Controllers/PengaturanTopbarController.php`, `app/Http/Controllers/LandingPageBuilderController.php` | modified | Perbaikan akses Administrator (bypass sidebar/mega menu, cek admin seragam) |
| `app/Http/Controllers/PenjualanController.php`, `app/Services/PenjualanCheckoutService.php`, `app/Services/NotaEditService.php` | modified | Administrator boleh susulan/edit langsung nota siapa pun; role lain tetap hanya pembuat nota |
| `tests/Feature/TemaPremiumTest.php`, `tests/Feature/TambahItemSusulanTest.php`, `tests/Feature/PenjualanSusulanModeTest.php`, `tests/Feature/EditNotaConcurrencyTest.php`, `tests/Feature/ChatStickyNoteV2Test.php` | modified | Test regresi admin, susulan, edit nota, catatan |
| `resources/views/penjualan/create.blade.php` | modified (MILIK USER, tidak disentuh agen) | Perubahan existing user (atribut `"read-only"`), bukan bagian audit |
| `.env.testing` | untracked | Konfigurasi DB uji terisolasi 127.0.0.1:3307; bukan rahasia produksi |
| `phpunit_full_final.txt` | untracked | Log suite penuh final (1949 tests, 8941 assertions, 0 error/failure, 109 skipped, exit 0) |
| `phpunit_finishing_rincian.txt`, `phpunit_susulan_admin.txt`, `phpunit_api_lockout.txt`, `phpunit_backup_test.txt`, `phpunit_pp_chat.txt`, `phpunit_tema_premium.txt` | untracked | Log batch verifikasi terkait |
| `C:\Users\User\AppData\Local\Temp\opencode\full_suite_audit.log` | artefak luar repo | Log suite penuh pra-perbaikan (1800 passed, 4 failed, 117 skipped) |
| `C:\Users\User\AppData\Local\Temp\opencode\composer_audit.txt` | artefak luar repo | Output `composer audit` |
| `C:\Users\User\AppData\Local\Temp\opencode\audit_fase2_test.log` | artefak luar repo | Log test keamanan baru |

Perintah reproduksi test keamanan baru:

```powershell
$env:APP_ENV='testing'; $env:DB_CONNECTION='mysql'; $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='percetakan_erp_v2maint_testing'; $env:DB_USERNAME='root'; $env:DB_PASSWORD=''
php artisan config:clear
php artisan test --filter=AuditKeamananFase2Test --colors=never
```

Catatan: tidak ada commit/push/merge/deploy yang dilakukan; produksi tidak disentuh. Perubahan kode aplikasi pada working tree mencakup F-01..F-06, R-01, optimasi `AppSetting`, perbaikan akses Administrator, dan rincian finishing (lihat bagian 9); `resources/views/penjualan/create.blade.php` adalah perubahan existing milik user dan tidak disentuh agen.
