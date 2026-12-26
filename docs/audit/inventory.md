# AUDIT KEAMANAN & QA — FASE 1: INVENTARISASI

Tanggal: 25 Desember 2026  
Repo kerja: `C:/xampp/htdocs/grafikaorionV2`  
Branch: `feat/fls280-finishing-v2`  
HEAD: `c72d5193e580f37916bbf3f5d344f30223fb38c3`  
Status fase: **FASE 1 SELESAI — FASE 2 seluruh temuan ditutup di working tree (lihat `docs/audit/report.md`; F-01..F-06, R-01 diperbaiki, R-02 terverifikasi lokal, suite penuh 1949 tests PASS; belum di-commit)**.

> **Sumber data & batasan.** Inventaris ini disusun dari pembacaan kode sumber/konfigurasi (statis) dan output `php artisan route:list --json` yang dijalankan dengan override environment ke database uji sintetis (`127.0.0.1:3307`, `percetakan_erp_v2maint_testing`), **bukan** database operasional. Tidak ada `.env`, kredensial, database produksi, atau layanan produksi yang diakses. Tidak ada kode aplikasi yang diubah. Tidak ada tes yang dijalankan pada Fase 1. Nilai rahasia tidak ditampilkan.

## 1. Stack, versi, dan dependensi utama

| Komponen | Versi / jenis | Bukti |
|---|---|---|
| PHP | 8.2.12 (ZTS, CLI) | `php -v` |
| Laravel | v12.77.0 | `composer.lock` |
| PHPUnit | 11.5.58 | `composer.lock` |
| Database yang dikonfigurasi | MySQL/MariaDB (config default `mysql`, port default 3306) | `config/database.php`; database aktual **BELUM DIVERIFIKASI** |
| Composer | 2.10.3 | `composer --version` |
| Node / npm | v24.22.2 / 11.19.1 | `node -v`, `npm -v` |
| Blade | Server-side template; 217 file `.blade.php` | `resources/views` |
| Livewire / Inertia / Filament / Sanctum | **Tidak terpasang** | `composer.json` + `composer.lock` |
| Frontend build | Vite 7.0.7 + Laravel Vite Plugin 2 + Tailwind CSS 4 (plugin Vite) | `package.json`, `vite.config.js` |
| Library frontend | Bootstrap 5.3.8 JS, Axios 1.21.1, SweetAlert2 11.26.20, animejs 4.5.0, motion 14.14.0, uplot 1.6.32, Playwright test 1.66 (dev) | `package.json` |
| Aset vendor lokal | jQuery, Select2, FontAwesome, html5-qrcode, qrcode-generator, Quill, pdf.js, es6-promise, SweetAlert2 | `public/vendor/` |
| PWA | Manifest `/manifest.webmanifest` + service worker `/sw.js` | `routes/web.php` |
| Scheduler | 9 jadwal di `routes/console.php` | `routes/console.php` |

Total paket Composer terpasang di lock: **127**. Ringkasan versi kunci: `laravel/framework v12.77.0`, `symfony/http-foundation v7.4.26`, `guzzlehttp/guzzle 7.18.0`, `nesbot/carbon 3.15.2`, `laravel-lang/lang 15.39.2`.

## 2. Struktur aplikasi dan komponen

### 2.1 Controller (`app/Http/Controllers`) — 92 file

- `AccountingPeriodController.php`
- `AksesController.php`
- `AkunController.php`
- `AkuntansiController.php`
- `AnalisisController.php`
- `Api/AuthController.php`
- `Api/DashboardController.php`
- `Api/KonsumenController.php`
- `Api/LaporanController.php`
- `Api/MonitoringCetakAgentController.php`
- `Api/PembayaranController.php`
- `Api/PenjualanApiController.php`
- `Api/ProdukController.php`
- `Api/SpkController.php`
- `Api/StokController.php`
- `Api/TransaksiController.php`
- `ApprovalController.php`
- `AuditLogController.php`
- `AuditOwnerController.php`
- `AuthController.php`
- `BackupController.php`
- `BahanBakuController.php`
- `BankController.php`
- `BerkasOrderController.php`
- `BerkasPrivatController.php`
- `BrandThemeController.php`
- `ChatController.php`
- `ClientLogController.php`
- `CollectingController.php`
- `Controller.php`
- `DashboardController.php`
- `DesainerKomisiController.php`
- `FinishingController.php`
- `FinishingHargaController.php`
- `GerbangLaporanClosingController.php`
- `GolonganController.php`
- `GudangController.php`
- `HargaPromoController.php`
- `HargaSiapCetakController.php`
- `JamKerjaController.php`
- `JasaController.php`
- `JasaHargaController.php`
- `JasaJahitController.php`
- `JenisBahanController.php`
- `Jersey/JerseyFinanceController.php`
- `Jersey/JerseyMasterController.php`
- `Jersey/JerseyOrderController.php`
- `KartuStokController.php`
- `KaryawanController.php`
- `KasKecilController.php`
- `Kasir/KasirController.php`
- `KatalogProdukController.php`
- `KategoriController.php`
- `KategoriKasKecilController.php`
- `KedatanganBahanController.php`
- `KonsumenController.php`
- `KonsumenDepositController.php`
- `KonsumenTimelineController.php`
- `LacakNotaController.php`
- `LandingPageBuilderController.php`
- `LaporanController.php`
- `LembarEvaluasiController.php`
- `LogAplikasiController.php`
- `MenuEditorController.php`
- `MerkController.php`
- `MesinController.php`
- `MonitoringCetakController.php`
- `PembelianBahanController.php`
- `PengaturanTopbarController.php`
- `PenjualanBarangController.php`
- `PenjualanController.php`
- `PlatformBelanjaController.php`
- `PostinganController.php`
- `ProdukController.php`
- `ProduksiController.php`
- `PublikController.php`
- `PurchaseOrderController.php`
- `PurchaseRequestController.php`
- `PwaController.php`
- `QcController.php`
- `QuotationController.php`
- `SatuanController.php`
- `SettingAplikasiController.php`
- `SettingHargaController.php`
- `SinyalController.php`
- `SpkController.php`
- `StickyNoteController.php`
- `StockOpnameController.php`
- `SupplierController.php`
- `TarifListrikDivisiController.php`
- `UserController.php`
- `WasteController.php`

### 2.2 Model (`app/Models`) — 86 file

`AccountingPeriod`, `AppSetting`, `ApprovalRequest`, `AuditLog`, `BackupLog`, `BagAkun`, `BahanBaku`, `Bank`, `BomFinishing`, `ChatBaca`, `ChatPesan`, `Finishing`, `FinishingHarga`, `GolonganKonsumen`, `Gudang`, `HargaPromo`, `Jasa`, `JasaHarga`, `JenisBahan`, `JerseyCategory`, `JerseyCollarType`, `JerseyComponent`, `JerseyDesigner`, `JerseyMaterial`, `JerseyOrder`, `JerseyOrderItem`, `JerseyOrderLine`, `JerseyOrderLineMaterial`, `JerseyOrderPayment`, `JerseyOrderSizeQuantity`, `JerseyPriceSetting`, `JerseyProductType`, `JerseySize`, `JerseySizeCollarUsage`, `JerseySizeComponentUsage`, `JerseySizeSleeveUsage`, `JerseySleeveType`, `JurnalUmum`, `KartuStok`, `Karyawan`, `KaryawanMesin`, `KasHarian`, `KasKecil`, `KasManual`, `Kategori`, `KategoriKasKecil`, `KedatanganBahan`, `KedatanganBahanDetail`, `Konsumen`, `KonsumenDeposit`, `LandingPage`, `LandingPageDraft`, `LandingPageMedia`, `LandingPageRevision`, `Menu`, `Merk`, `Mesin`, `MonitoringAgent`, `MonitoringEvent`, `MonitoringMachine`, `NotaEditRequest`, `PembayaranRiwayat`, `PembelianBahan`, `PembelianBahanDetail`, `PlatformBelanja`, `Post`, `PostKategori`, `Produk`, `PurchaseOrder`, `PurchaseOrderDetail`, `PurchaseRequest`, `PurchaseRequestDetail`, `Quotation`, `QuotationItem`, `Role`, `RolePermission`, `Satuan`, `SettingHarga`, `StickyNote`, `StockOpname`, `StockOpnameDetail`, `Supplier`, `TopbarTab`, `Transaksi`, `TransaksiDetail`, `User`.

### 2.3 Policy, FormRequest, Job, Event, Listener, Observer, Notification, Mail

| Jenis | Jumlah | Catatan |
|---|---:|---|
| Policy (`app/Policies`) | 0 | Direktori tidak ada; otorisasi dilakukan manual di controller/middleware/`Izin`. |
| FormRequest (`app/Http/Requests`) | 0 | Validasi dilakukan di controller. |
| Job (`app/Jobs`) | 0 | Tidak ada antrean job. |
| Event / Listener / Observer | 0 | Direktori tidak ada. |
| Notification / Mail | 0 | Direktori tidak ada; tidak ada pengiriman email aplikasi. |
| Provider | 1 | `app/Providers/AppServiceProvider.php` |
| Enum | 4 | `StatusNota`, `StatusOrder`, `StatusPembayaran`, `StatusSpk` |
| Service | 58 | `app/Services/*` |
| Support helper | 22 | `app/Support/*` |
| Webhook / callback pembayaran | 0 ditemukan | Pencarian `webhook`, `callback`, `ipn`, `midtrans`, `xendit`, `tripay` tidak menemukan route/controller terkait. |

### 2.4 Middleware (`app/Http/Middleware`) — 11 file

| File | Alias / Posisi | Fungsi ringkas |
|---|---|---|
| `ApiAuth.php` | `api.auth` | Wajib Bearer token (menolak `?api_token=`), validasi SHA-256, set user request. |
| `ApiPreparationGate.php` | grup `api` (kecuali agent) | Fail-closed 503 bila `orion_api.enabled` false. |
| `ApiRbac.php` | `api.rbac` | RBAC endpoint API via `Izin::boleh()` + peta `config/orion_api.php`. |
| `CheckMenuAccess.php` | `menu.access` | Penegakan izin menu per path/aksi; Administrator bypass; fail-closed untuk path tak terpetakan; Owner baca-saja. |
| `HanyaAdministrator.php` | `hanya.admin` | Hanya role bernama diawali `Administrator`. |
| `HeaderKeamanan.php` | global | CSP, HSTS (HTTPS), X-Content-Type-Options, Referrer-Policy, X-Frame-Options, Permissions-Policy. |
| `MonitoringCetakAgent.php` | `monitoring-cetak-agent` | Token agent `X-Agent-Token` (hash SHA-256) + flag `monitoring_cetak.enabled`. |
| `PastikanUserAktif.php` | grup `web` | Logout paksa akun `is_active` bukan 1. |
| `RestrictInputOnlyRoles.php` | `restrict.input-only` | Tolak role `Operator Desain` pada route mutasi tertentu. |
| `SubmitSekaliJalan.php` | `sekali.jalan` (grup `web`) | Idempotensi kirim berdasarkan `submit_id` (cache). |
| `ThrottleWriteRequests.php` | `throttle.write` | Batas 180 request tulis/menit per user. |

Rate limiter route didefinisikan di `app/Providers/AppServiceProvider.php` (`login`, `polling`, `api-token`, `api`, `agent-ping`, `agent-event`) atau memakai limiter bawaan Laravel (`throttle:10,1`, `throttle:20,1`, `throttle:30,1`).

### 2.5 Artisan Command (`app/Console/Commands`) — 23 file

| File | Signature |
|---|---|
| `AuditIntegritasCommand.php` | `audit:integritas {--json}` |
| `BackupVerifyCommand.php` | `backup:verify {--tipe=daily}` |
| `BerkasAliasAwalCommand.php` | `berkas:alias-awal` |
| `BerkasRekonsiliasiCommand.php` | `berkas:rekonsiliasi` |
| `ConfigCacheAmanCommand.php` | `app:config-cache` |
| `DeployPeriksaCommand.php` | `deploy:periksa` |
| `IsiDataDemoCommand.php` | `demo:isi {--tambah} {--tanpa-backup} {--yes}` |
| `JerseySizeAnakCommand.php` | `jersey:size-anak {--simulasi} {--tanpa-backup}` |
| `KainBrazilCommand.php` | `data:kain-brazil {--tanpa-backup}` |
| `KoreksiJerseyCommand.php` | `jersey:koreksi-pembukuan {--terapkan}` |
| `LogPeriksaCommand.php` | `log:periksa` |
| `MonitoringCetakBersihkanCommand.php` | `monitoring-cetak:bersihkan {--hari=}` |
| `MonitoringCetakCreateAgentCommand.php` | `monitoring-cetak:create-agent` |
| `MonitoringCetakSeedMesinsCommand.php` | `monitoring-cetak:seed-machines` |
| `NotaAuditAiCommand.php` | `nota:audit-ai` |
| `ProduksiCekCommand.php` | `produksi:cek {--json}` |
| `RapikanDataCommand.php` | `data:rapikan {--pratinjau}` |
| `ResetDataUjiCommand.php` | `data:reset-uji {--jersey=} {--dry-run} {--force}` |
| `RunBackupCommand.php` | `backup:run {tipe=daily}` |
| `SaldoAwalCommand.php` | `akuntansi:saldo-awal` |
| `SelaraskanStatusPembayaranCommand.php` | `kas:selaraskan-status` |
| `TintaEpsonRolandCommand.php` | `data:tinta-epson-roland {--simulasi} {--tanpa-backup}` |
| `TintaPisahWarnaCommand.php` | `data:tinta-pisah-warna {--simulasi} {--tanpa-backup}` |

### 2.6 API (`routes/api.php`) — 21 route

| Method | URI | Controller@method | Middleware | Akses |
|---|---|---|---|---|
| `POST` | `/api/auth/logout` | `App\Http\Controllers\Api\AuthController@logout` | `api, api.auth` | Pemegang Bearer token valid (api.auth); gate orion_api.enabled (503 jika OFF) |
| `POST` | `/api/auth/token` | `App\Http\Controllers\Api\AuthController@generateToken` | `api, throttle:api-token` | POST kredensial user valid -> terbitkan Bearer token (policy ApiAuth); throttle:api-token; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/dashboard/kpi` | `App\Http\Controllers\Api\DashboardController@kpi` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Audit Bulanan Owner [60] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/konsumen` | `App\Http\Controllers\Api\KonsumenController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/konsumen/{id}` | `App\Http\Controllers\Api\KonsumenController@show` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/laporan/kas` | `App\Http\Controllers\Api\LaporanController@kas` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Laporan Kas [29] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/laporan/penjualan` | `App\Http\Controllers\Api\LaporanController@penjualan` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Laporan Order [25] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/laporan/piutang` | `App\Http\Controllers\Api\LaporanController@piutang` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Laporan Piutang [44] aksi view; gate orion_api.enabled (503 jika OFF) |
| `POST` | `/api/monitoring-cetak/agent/event` | `App\Http\Controllers\Api\MonitoringCetakAgentController@event` | `api, monitoring-cetak-agent, throttle:agent-event` | Agent monitoring (header X-Agent-Token) + flag monitoring_cetak.enabled; throttle agent |
| `POST` | `/api/monitoring-cetak/agent/hello` | `App\Http\Controllers\Api\MonitoringCetakAgentController@hello` | `api, monitoring-cetak-agent, throttle:agent-ping` | Agent monitoring (header X-Agent-Token) + flag monitoring_cetak.enabled; throttle agent |
| `POST` | `/api/monitoring-cetak/agent/ping` | `App\Http\Controllers\Api\MonitoringCetakAgentController@ping` | `api, monitoring-cetak-agent, throttle:agent-ping` | Agent monitoring (header X-Agent-Token) + flag monitoring_cetak.enabled; throttle agent |
| `GET\|HEAD` | `/api/pembayaran` | `App\Http\Controllers\Api\PembayaranController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Kasir [16] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/produk` | `App\Http\Controllers\Api\ProdukController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/produk/{id}` | `App\Http\Controllers\Api\ProdukController@show` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/spk` | `App\Http\Controllers\Api\SpkController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu SPK [22] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/stok` | `App\Http\Controllers\Api\StokController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Master Bahan [1], Laporan Stok Bahan Baku [46] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/stok/{id}/kartu` | `App\Http\Controllers\Api\StokController@kartu` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Master Bahan [1], Laporan Stok Bahan Baku [46] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/transaksi` | `App\Http\Controllers\Api\TransaksiController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Riwayat Nota [61] aksi view; gate orion_api.enabled (503 jika OFF) |
| `POST` | `/api/transaksi` | `App\Http\Controllers\Api\TransaksiController@store` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi add; gate orion_api.enabled (503 jika OFF); gate khusus orion_api.checkout.enabled (503 jika OFF); Owner (roles_baca_saja) ditolak |
| `GET\|HEAD` | `/api/transaksi/{id}` | `App\Http\Controllers\Api\TransaksiController@show` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Riwayat Nota [61] aksi view; gate orion_api.enabled (503 jika OFF) |
| `GET\|HEAD` | `/api/transaksi/{id}/pembayaran` | `App\Http\Controllers\Api\PembayaranController@untukTransaksi` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Kasir [16] aksi view; gate orion_api.enabled (503 jika OFF) |

Catatan API: rute publik menggunakan Bearer token; `orion_api.enabled` dan `orion_api.checkout.enabled` default **false** (fail-closed). Status nilai environment produksi **BELUM DIVERIFIKASI** tanpa membaca `.env`. Sejak perbaikan R-01, `POST /api/auth/token` juga tunduk pada lockout cache yang sama dengan login web (10 gagal/15 menit per IP+username, balas 429 saat terkunci).

## 3. Matriks role x fitur

### 3.1 Role yang terdaftar di kode/migrasi

| Role | Sumber | Perilaku khusus di middleware/konfigurasi |
|---|---|---|
| Administrator | `DatabaseSeeder`, `HanyaAdministrator` | Bypass `CheckMenuAccess` dan `ApiRbac`; selalu boleh harga; satu-satunya role yang lolos prefix nama `Administrator` di `hanya.admin`. |
| Operator Desain | `DatabaseSeeder` | Dibatasi input order; `restrict.input-only` menolak mutasi tertentu; `menu_access.hanya_lihat` membatasi modul produksi [22,23,24,56,57,1,65] hanya lihat; `boleh_lihat_harga` default dimatikan oleh migrasi. |
| Operator Produksi | migrasi `2026_09_11_140000` | Role sempit; menu awal SPK/Produksi/Finishing; `boleh_lihat_harga=false`. |
| Gudang | migrasi `2026_09_11_150000` | Menu awal Bahan Baku/Kedatangan Bahan/Gudang; `boleh_lihat_harga` default role. |
| Kasir | `DatabaseSeeder` + migrasi ekspansi keuangan | Akses kasir/keuangan sesuai `role_permissions`; dikecualikan dari `jersey/master` lewat `kecualikan_path`. |
| Owner | migrasi `2026_09_26_100000` | `roles_baca_saja`: semua request non-GET/HEAD ditolak 403; `boleh_lihat_harga=true`. |
| Role kustom | dibuat lewat UI Hak Akses | Mengikuti `role_permissions`/`user_permissions` di database; **belum diverifikasi** tanpa membaca DB. |

Catatan penting: isi sebenarnya `role_permissions` dan `user_permissions` berada di database dan **tidak dibaca** pada fase ini (larangan menyentuh DB produksi). Karena itu, untuk role selain Administrator, akses dinyatakan sebagai **syarat menu + aksi**, bukan daftar role final. Verifikasi aktual harus dilakukan pada Fase 2 di database uji terisolasi atau ekspor read-only yang disetujui.

### 3.2 Matriks fitur (berdasarkan middleware/konfigurasi)

Keterangan: ✅ = diizinkan oleh aturan kode (dengan syarat menu terpenuhi); ⚠️ = hanya jika `role_permissions`/`user_permissions` memberi izin; ❌ = ditolak secara eksplisit; n/a = tidak relevan.

| Fitur / kelompok route | Guest | Semua user login | Administrator | Owner (baca-saja) | Operator Desain | Role lain (Kasir/Produksi/Gudang/kustom) |
|---|---|---|---|---|---|---|
| Login, landing page, lacak nota publik, manifest/SW | ✅ (throttle) | ✅ | ✅ | ✅ | ✅ | ✅ |
| Health check `/up`; `GET/PUT /storage/{path}` (disk lokal) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Dashboard `/dashboard`, `/dashboard/api/kpi` | ❌ | ✅ (always_allow) | ✅ | ✅ | ✅ | ✅ |
| Chat tim, catatan sticky, sinyal, berkas privat (`/storage/{folder}/{path}`), profil foto, client-log (tanpa `menu.access`) | ❌ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Master Bahan, Kartu Stok, Stock Opname, Waste | ❌ | ❌ | ✅ | ⚠️ hanya lihat bila menu [1,53,57] diberikan | ⚠️ hanya lihat untuk [1,53,57] (modul terkunci `hanya_lihat`; path tertentu) | ⚠️ sesuai menu [1,53,57] |
| Penjualan/Kasir, Penjualan Barang, Quotation | ❌ | ❌ | ✅ | ⚠️ hanya lihat bila menu diberikan | ⚠️ sesuai menu [3,41,48,58]; `restrict.input-only` menolak mutasi tertentu; GET create/edit butuh aksi add/edit | ⚠️ sesuai menu [3,41,16,48,58] |
| Pembelian Bahan, Purchase Request/Order, Kedatangan Bahan | ❌ | ❌ | ✅ | ⚠️ hanya lihat bila menu diberikan | ⚠️ sesuai menu [17,20,54,55] (menu 1/20/54/55 bisa terkunci `hanya_lihat`) | ⚠️ sesuai menu [17,20,54,55] |
| SPK, Produksi, Collecting, QC, Waste, Finishing | ❌ | ❌ | ✅ | ⚠️ hanya lihat bila menu [21,22,23,24,56,57] diberikan | ⚠️ hanya lihat untuk [22,23,24,56,57] (menu [21] tidak termasuk `hanya_lihat`) | ⚠️ sesuai menu [21,22,23,24,56,57] |
| Jersey (order/master/keuangan) | ❌ | ❌ | ✅ | ⚠️ hanya lihat bila menu diberikan | ⚠️ sesuai menu [38,42]; `restrict.input-only` menolak mutasi tertentu; GET create/edit butuh add/edit | ⚠️ sesuai menu [38,42,43]; Kasir ditolak di `jersey/master` untuk SEMUA metode (GET/POST/PUT/PATCH/DELETE) setelah perbaikan F-02 |
| Keuangan: Akun, Akuntansi, Kas Kecil, Deposit, Jasa Jahit, Laporan | ❌ | ❌ | ✅ | ⚠️ hanya lihat bila menu diberikan | ⚠️ sesuai menu (menu tertentu terkunci `hanya_lihat`, harga dapat menutup halaman) | ⚠️ sesuai menu [29,35,36,39,40,44,45,46,47,65,68,69] |
| Approval, Accounting Period, Backup, Audit Owner, Log Aktivitas, Log Aplikasi | ❌ | ❌ | ✅ | ⚠️ hanya lihat [50,51,52,60] bila diberikan (non-GET ditolak) | ❌ untuk aksi tulis; ⚠️ baca bila diberi menu; route `hanya.admin` ❌ | ⚠️ sesuai menu; route `hanya.admin` ❌ |
| Setting Akses, Menu Editor, Data User, Backup | ❌ | ❌ | ✅ | ❌ mutasi; ⚠️ GET hanya bila menu & lolos aturan | ❌ mutasi; ⚠️ GET bila menu | ⚠️ sesuai menu; route `hanya.admin` (mis. `/setting-akses`, `/menu-editor`, `/users/{id}/akses`, `POST /backup/jalankan`) ❌ |
| API eksternal (`/api/*` selain agent) | ⚠️ `POST /api/auth/token` saja (kredensial valid) + gate `orion_api.enabled` | ❌ | ✅ jika gate `orion_api.enabled` aktif | ⚠️ GET bila gate+token+menu; non-GET ditolak | ⚠️ sesuai menu + token; `POST /api/transaksi` juga butuh `orion_api.checkout.enabled` | ⚠️ sesuai `config/orion_api.php` + token + gate |
| Agent monitoring cetak (`/api/monitoring-cetak/agent/*`) | ❌ | ❌ | ❌ (token agent) | ❌ | ❌ | ✅ hanya dengan header `X-Agent-Token` valid + flag `monitoring_cetak.enabled` aktif |
| Halaman harga khusus (`khusus_harga`) | ❌ | ❌ | ✅ | ⚠️ tergantung `roles.boleh_lihat_harga=1` | ⚠️ tergantung `roles.boleh_lihat_harga` (default migrasi Operator Desain = 0) | ⚠️ hanya bila `roles.boleh_lihat_harga=1` |

## 4. Daftar seluruh route (477 route)

Kolom **Akses (aturan kode)** diturunkan dari middleware route + `config/menu_access.php` + `config/orion_api.php`. Untuk role non-Administrator, akses efektif tetap bergantung pada isi tabel `role_permissions` dan `user_permissions` (lihat catatan §3.1). `menu [n]` merujuk id menu di database.

| # | Method | URI | Name | Controller@method | Middleware | Akses (aturan kode) |
|---:|---|---|---|---|---|---|
| 1 | `GET\|HEAD` | `/` | `beranda` | `App\Http\Controllers\AuthController@showLogin` | `web` | Publik (tanpa auth) |
| 2 | `GET\|HEAD` | `/accounting-period` | `accounting-period.index` | `App\Http\Controllers\AccountingPeriodController@index` | `web, auth, menu.access, throttle.write` | Menu Accounting Period [51] aksi view (throttle.write) |
| 3 | `PATCH` | `/accounting-period/buka` | `accounting-period.buka` | `App\Http\Controllers\AccountingPeriodController@buka` | `web, auth, menu.access, throttle.write` | Menu Accounting Period [51] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 4 | `PATCH` | `/accounting-period/tutup` | `accounting-period.tutup` | `App\Http\Controllers\AccountingPeriodController@tutup` | `web, auth, menu.access, throttle.write` | Menu Accounting Period [51] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 5 | `GET\|HEAD` | `/ajax/bahan` | `ajax.bahan` | `App\Http\Controllers\KedatanganBahanController@ajaxBahan` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi view (throttle.write) |
| 6 | `GET\|HEAD` | `/akun` | `akun.index` | `App\Http\Controllers\AkunController@index` | `web, auth, menu.access, throttle.write` | Menu Chart of Accounts [35] aksi view (throttle.write) |
| 7 | `POST` | `/akun` | `akun.store` | `App\Http\Controllers\AkunController@store` | `web, auth, menu.access, throttle.write` | Menu Chart of Accounts [35] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 8 | `PUT\|PATCH` | `/akun/{akun}` | `akun.update` | `App\Http\Controllers\AkunController@update` | `web, auth, menu.access, throttle.write` | Menu Chart of Accounts [35] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 9 | `DELETE` | `/akun/{akun}` | `akun.destroy` | `App\Http\Controllers\AkunController@destroy` | `web, auth, menu.access, throttle.write` | Menu Chart of Accounts [35] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 10 | `PATCH` | `/akun/{id}/toggle-active` | `akun.toggle-active` | `App\Http\Controllers\AkunController@toggleActive` | `web, auth, menu.access, throttle.write` | Menu Chart of Accounts [35] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 11 | `GET\|HEAD` | `/akuntansi/buku-besar` | `akuntansi.buku-besar` | `App\Http\Controllers\AkuntansiController@bukuBesar` | `web, auth, menu.access, throttle.write` | Menu Laporan Keuangan [36] aksi view (throttle.write) |
| 12 | `GET\|HEAD` | `/akuntansi/jurnal` | `akuntansi.jurnal` | `App\Http\Controllers\AkuntansiController@jurnal` | `web, auth, menu.access, throttle.write` | Menu Laporan Keuangan [36] aksi view (throttle.write) |
| 13 | `GET\|HEAD` | `/akuntansi/laba-rugi` | `akuntansi.laba-rugi` | `App\Http\Controllers\AkuntansiController@labaRugi` | `web, auth, menu.access, throttle.write` | Menu Laporan Keuangan [36] aksi view (throttle.write) |
| 14 | `GET\|HEAD` | `/akuntansi/neraca` | `akuntansi.neraca` | `App\Http\Controllers\AkuntansiController@neraca` | `web, auth, menu.access, throttle.write` | Menu Laporan Keuangan [36] aksi view (throttle.write) |
| 15 | `GET\|HEAD` | `/akuntansi/neraca-saldo` | `akuntansi.neraca-saldo` | `App\Http\Controllers\AkuntansiController@neracaSaldo` | `web, auth, menu.access, throttle.write` | Menu Laporan Keuangan [36] aksi view (throttle.write) |
| 16 | `GET\|HEAD` | `/akuntansi/perbandingan` | `akuntansi.perbandingan` | `App\Http\Controllers\AkuntansiController@perbandingan` | `web, auth, menu.access, throttle.write` | Menu Laporan Keuangan [36] aksi view (throttle.write) |
| 17 | `GET\|HEAD` | `/analisis` | `laporan.analisis` | `App\Http\Controllers\AnalisisController@analisis` | `web, auth, menu.access, throttle.write` | 403 fail-closed (path belum dipetakan di menu_access) (throttle.write) |
| 18 | `GET\|HEAD` | `/analisis/csv` | `laporan.analisis-csv` | `App\Http\Controllers\AnalisisController@analisisCsv` | `web, auth, menu.access, throttle.write` | 403 fail-closed (path belum dipetakan di menu_access) (throttle.write) |
| 19 | `POST` | `/api/auth/logout` | `api.auth.logout` | `App\Http\Controllers\Api\AuthController@logout` | `api, api.auth` | Pemegang Bearer token valid (api.auth); gate orion_api.enabled (503 jika OFF) |
| 20 | `POST` | `/api/auth/token` | `api.auth.token` | `App\Http\Controllers\Api\AuthController@generateToken` | `api, throttle:api-token` | POST kredensial user valid -> terbitkan Bearer token (policy ApiAuth); throttle:api-token; gate orion_api.enabled (503 jika OFF) |
| 21 | `GET\|HEAD` | `/api/dashboard/kpi` | `api.dashboard.kpi` | `App\Http\Controllers\Api\DashboardController@kpi` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Audit Bulanan Owner [60] aksi view; gate orion_api.enabled (503 jika OFF) |
| 22 | `GET\|HEAD` | `/api/konsumen` | `api.konsumen.index` | `App\Http\Controllers\Api\KonsumenController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| 23 | `GET\|HEAD` | `/api/konsumen/{id}` | `api.konsumen.show` | `App\Http\Controllers\Api\KonsumenController@show` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| 24 | `GET\|HEAD` | `/api/laporan/kas` | `api.laporan.kas` | `App\Http\Controllers\Api\LaporanController@kas` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Laporan Kas [29] aksi view; gate orion_api.enabled (503 jika OFF) |
| 25 | `GET\|HEAD` | `/api/laporan/penjualan` | `api.laporan.penjualan` | `App\Http\Controllers\Api\LaporanController@penjualan` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Laporan Order [25] aksi view; gate orion_api.enabled (503 jika OFF) |
| 26 | `GET\|HEAD` | `/api/laporan/piutang` | `api.laporan.piutang` | `App\Http\Controllers\Api\LaporanController@piutang` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Laporan Piutang [44] aksi view; gate orion_api.enabled (503 jika OFF) |
| 27 | `POST` | `/api/monitoring-cetak/agent/event` | `-` | `App\Http\Controllers\Api\MonitoringCetakAgentController@event` | `api, monitoring-cetak-agent, throttle:agent-event` | Agent monitoring (header X-Agent-Token) + flag monitoring_cetak.enabled; throttle agent |
| 28 | `POST` | `/api/monitoring-cetak/agent/hello` | `-` | `App\Http\Controllers\Api\MonitoringCetakAgentController@hello` | `api, monitoring-cetak-agent, throttle:agent-ping` | Agent monitoring (header X-Agent-Token) + flag monitoring_cetak.enabled; throttle agent |
| 29 | `POST` | `/api/monitoring-cetak/agent/ping` | `-` | `App\Http\Controllers\Api\MonitoringCetakAgentController@ping` | `api, monitoring-cetak-agent, throttle:agent-ping` | Agent monitoring (header X-Agent-Token) + flag monitoring_cetak.enabled; throttle agent |
| 30 | `GET\|HEAD` | `/api/pembayaran` | `api.pembayaran.index` | `App\Http\Controllers\Api\PembayaranController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Kasir [16] aksi view; gate orion_api.enabled (503 jika OFF) |
| 31 | `GET\|HEAD` | `/api/penjualan/check-stok` | `-` | `App\Http\Controllers\Api\PenjualanApiController@checkStok` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 32 | `GET\|HEAD` | `/api/penjualan/get-harga-finishing/{id_finishing}/{qty}` | `-` | `App\Http\Controllers\Api\PenjualanApiController@getHargaFinishing` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 33 | `GET\|HEAD` | `/api/penjualan/get-harga-jasa/{id_jasa}/{qty}` | `-` | `App\Http\Controllers\Api\PenjualanApiController@getHargaJasa` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 34 | `GET\|HEAD` | `/api/penjualan/get-harga/{id_produk}/{id_golongan}/{qty}` | `-` | `App\Http\Controllers\Api\PenjualanApiController@getHarga` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 35 | `GET\|HEAD` | `/api/penjualan/produk/{id}` | `-` | `App\Http\Controllers\Api\PenjualanApiController@getDetailProduk` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 36 | `GET\|HEAD` | `/api/produk` | `api.produk.index` | `App\Http\Controllers\Api\ProdukController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| 37 | `GET\|HEAD` | `/api/produk/{id}` | `api.produk.show` | `App\Http\Controllers\Api\ProdukController@show` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi view; gate orion_api.enabled (503 jika OFF) |
| 38 | `GET\|HEAD` | `/api/spk` | `api.spk.index` | `App\Http\Controllers\Api\SpkController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu SPK [22] aksi view; gate orion_api.enabled (503 jika OFF) |
| 39 | `GET\|HEAD` | `/api/stok` | `api.stok.index` | `App\Http\Controllers\Api\StokController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Master Bahan [1], Laporan Stok Bahan Baku [46] aksi view; gate orion_api.enabled (503 jika OFF) |
| 40 | `GET\|HEAD` | `/api/stok/{id}/kartu` | `api.stok.kartu` | `App\Http\Controllers\Api\StokController@kartu` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Master Bahan [1], Laporan Stok Bahan Baku [46] aksi view; gate orion_api.enabled (503 jika OFF) |
| 41 | `GET\|HEAD` | `/api/transaksi` | `api.transaksi.index` | `App\Http\Controllers\Api\TransaksiController@index` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Riwayat Nota [61] aksi view; gate orion_api.enabled (503 jika OFF) |
| 42 | `POST` | `/api/transaksi` | `api.transaksi.store` | `App\Http\Controllers\Api\TransaksiController@store` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Kasir Utama (Input Order) [41] aksi add; gate orion_api.enabled (503 jika OFF); gate khusus orion_api.checkout.enabled (503 jika OFF); Owner (roles_baca_saja) ditolak |
| 43 | `GET\|HEAD` | `/api/transaksi/{id}` | `api.transaksi.show` | `App\Http\Controllers\Api\TransaksiController@show` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Transaksi Baru [3], Riwayat Nota [61] aksi view; gate orion_api.enabled (503 jika OFF) |
| 44 | `GET\|HEAD` | `/api/transaksi/{id}/pembayaran` | `api.transaksi.pembayaran` | `App\Http\Controllers\Api\PembayaranController@untukTransaksi` | `api, throttle:api, api.auth, api.rbac` | Bearer token + RBAC menu Kasir [16] aksi view; gate orion_api.enabled (503 jika OFF) |
| 45 | `GET\|HEAD` | `/approval` | `approval.index` | `App\Http\Controllers\ApprovalController@index` | `web, auth, menu.access, throttle.write` | Menu Approval Workflow [50] aksi view (throttle.write) |
| 46 | `PATCH` | `/approval/{approvalRequest}/approve` | `approval.approve` | `App\Http\Controllers\ApprovalController@approve` | `web, auth, menu.access, throttle.write` | Menu Approval Workflow [50] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 47 | `PATCH` | `/approval/{approvalRequest}/reject` | `approval.reject` | `App\Http\Controllers\ApprovalController@reject` | `web, auth, menu.access, throttle.write` | Menu Approval Workflow [50] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 48 | `GET\|HEAD` | `/audit-owner` | `audit-owner.index` | `App\Http\Controllers\AuditOwnerController@index` | `web, auth, menu.access, throttle.write` | Menu Audit Bulanan Owner [60] aksi view (throttle.write) |
| 49 | `GET\|HEAD` | `/audit-owner/csv` | `audit-owner.csv` | `App\Http\Controllers\AuditOwnerController@csv` | `web, auth, menu.access, throttle.write` | Menu Audit Bulanan Owner [60] aksi view (throttle.write) |
| 50 | `GET\|HEAD` | `/baca/{slug}` | `publik.baca` | `App\Http\Controllers\PublikController@baca` | `web` | Publik (tanpa auth) |
| 51 | `GET\|HEAD` | `/backup` | `backup.index` | `App\Http\Controllers\BackupController@index` | `web, auth, menu.access, throttle.write` | Menu Backup & Recovery [52] aksi view (throttle.write) |
| 52 | `POST` | `/backup/jalankan` | `backup.jalankan` | `App\Http\Controllers\BackupController@jalankan` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 53 | `GET\|HEAD` | `/bahan-baku` | `bahan.index` | `App\Http\Controllers\BahanBakuController@index` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi view (throttle.write) |
| 54 | `POST` | `/bahan-baku` | `bahan.store` | `App\Http\Controllers\BahanBakuController@store` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 55 | `POST` | `/bahan-baku/bulk-delete` | `bahan.bulk-delete` | `App\Http\Controllers\BahanBakuController@bulkDelete` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi delete; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 56 | `PUT` | `/bahan-baku/{id_bahan}` | `bahan.update` | `App\Http\Controllers\BahanBakuController@update` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 57 | `DELETE` | `/bahan-baku/{id_bahan}` | `bahan.destroy` | `App\Http\Controllers\BahanBakuController@destroy` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi delete; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 58 | `PATCH` | `/bahan-baku/{id_bahan}/harga` | `bahan.update-harga` | `App\Http\Controllers\BahanBakuController@updateHarga` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 59 | `PATCH` | `/bahan-baku/{id_bahan}/toggle-status` | `bahan.toggle-status` | `App\Http\Controllers\BahanBakuController@toggleStatus` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 60 | `GET\|HEAD` | `/bank` | `bank.index` | `App\Http\Controllers\BankController@index` | `web, auth, menu.access, throttle.write` | Menu Bank [11] aksi view (throttle.write) |
| 61 | `POST` | `/bank` | `bank.store` | `App\Http\Controllers\BankController@store` | `web, auth, menu.access, throttle.write` | Menu Bank [11] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 62 | `PUT\|PATCH` | `/bank/{bank}` | `bank.update` | `App\Http\Controllers\BankController@update` | `web, auth, menu.access, throttle.write` | Menu Bank [11] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 63 | `DELETE` | `/bank/{bank}` | `bank.destroy` | `App\Http\Controllers\BankController@destroy` | `web, auth, menu.access, throttle.write` | Menu Bank [11] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 64 | `GET\|HEAD` | `/berkas-order/{idTransaksi}` | `berkas-order.show` | `App\Http\Controllers\BerkasOrderController@show` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Produksi [23] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 65 | `POST` | `/berkas-order/{idTransaksi}/unggah` | `berkas-order.unggah` | `App\Http\Controllers\BerkasOrderController@unggah` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Produksi [23] / Kasir Utama (Input Order) [41] aksi add; Operator Desain hanya lewat menu Transaksi Baru [3], Kasir Utama (Input Order) [41] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 66 | `GET\|HEAD` | `/catatan` | `catatan.index` | `App\Http\Controllers\StickyNoteController@index` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 67 | `POST` | `/catatan` | `catatan.store` | `App\Http\Controllers\StickyNoteController@store` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 68 | `GET\|HEAD` | `/catatan/konsumen` | `catatan.konsumen` | `App\Http\Controllers\StickyNoteController@cariKonsumen` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 69 | `GET\|HEAD` | `/catatan/pesanan` | `catatan.pesanan` | `App\Http\Controllers\StickyNoteController@cariPesanan` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 70 | `PATCH` | `/catatan/{id}` | `catatan.update` | `App\Http\Controllers\StickyNoteController@update` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 71 | `DELETE` | `/catatan/{id}` | `catatan.destroy` | `App\Http\Controllers\StickyNoteController@destroy` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 72 | `GET\|HEAD` | `/chat/avatar/{id_user}` | `chat.avatar` | `App\Http\Controllers\ChatController@avatar` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 73 | `POST` | `/chat/baca` | `chat.baca` | `App\Http\Controllers\ChatController@tandaiBaca` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 74 | `GET\|HEAD` | `/chat/berkas/{id}` | `chat.berkas` | `App\Http\Controllers\ChatController@unduhBerkas` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 75 | `POST` | `/chat/kirim` | `chat.kirim` | `App\Http\Controllers\ChatController@kirim` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 76 | `GET\|HEAD` | `/chat/pesan` | `chat.pesan` | `App\Http\Controllers\ChatController@index` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 77 | `PATCH` | `/chat/pesan/{id}` | `chat.update` | `App\Http\Controllers\ChatController@perbarui` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 78 | `DELETE` | `/chat/pesan/{id}` | `chat.hapus` | `App\Http\Controllers\ChatController@hapus` | `web, auth, throttle.write` | Semua user login (throttle.write) |
| 79 | `GET\|HEAD` | `/chat/tujuan` | `chat.tujuan` | `App\Http\Controllers\ChatController@tujuan` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 80 | `POST` | `/client-log` | `client-log.store` | `App\Http\Controllers\ClientLogController@store` | `web, auth, throttle:30,1` | Semua user login (throttle:30,1) |
| 81 | `GET\|HEAD` | `/collecting` | `collecting.index` | `App\Http\Controllers\CollectingController@index` | `web, auth, menu.access, throttle.write` | Menu Collecting [24] aksi view (throttle.write) |
| 82 | `GET\|HEAD` | `/collecting/cek-antrian-baru` | `collecting.cek-antrian-baru` | `App\Http\Controllers\CollectingController@cekAntrianBaru` | `web, auth, menu.access, throttle.write, throttle:polling` | Menu Collecting [24] aksi view (throttle:polling, throttle.write) |
| 83 | `PATCH` | `/collecting/{id}/proses` | `collecting.proses` | `App\Http\Controllers\CollectingController@proses` | `web, auth, menu.access, throttle.write` | Menu Collecting [24] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 84 | `GET\|HEAD` | `/dashboard` | `dashboard` | `App\Http\Controllers\DashboardController@index` | `web, auth, menu.access, throttle.write` | Semua user login (always_allow: dashboard) (throttle.write) |
| 85 | `GET\|HEAD` | `/dashboard/api/kpi` | `dashboard.kpi-api` | `App\Http\Controllers\DashboardController@kpiApi` | `web, auth, menu.access, throttle.write, throttle:polling` | Semua user login (always_allow: dashboard) (throttle:polling, throttle.write) |
| 86 | `GET\|HEAD` | `/eksekutif` | `eksekutif.dashboard` | `App\Http\Controllers\AnalisisController@dashboard` | `web, auth, menu.access, throttle.write` | Menu Audit Bulanan Owner [60] aksi view (throttle.write) |
| 87 | `GET\|HEAD` | `/finishing` | `finishing.index` | `App\Http\Controllers\FinishingController@index` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi view (throttle.write) |
| 88 | `POST` | `/finishing` | `finishing.store` | `App\Http\Controllers\FinishingController@store` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 89 | `PATCH` | `/finishing-harga/{id}` | `finishing.harga.update` | `App\Http\Controllers\FinishingHargaController@update` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 90 | `DELETE` | `/finishing-harga/{id}` | `finishing.harga.destroy` | `App\Http\Controllers\FinishingHargaController@destroy` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 91 | `PUT\|PATCH` | `/finishing/{finishing}` | `finishing.update` | `App\Http\Controllers\FinishingController@update` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 92 | `DELETE` | `/finishing/{finishing}` | `finishing.destroy` | `App\Http\Controllers\FinishingController@destroy` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 93 | `POST` | `/finishing/{id}/harga` | `finishing.harga.store` | `App\Http\Controllers\FinishingHargaController@store` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Finishing [21] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 94 | `GET\|HEAD` | `/golongan` | `golongan.index` | `App\Http\Controllers\GolonganController@index` | `web, auth, menu.access, throttle.write` | Menu Golongan Konsumen [8] / menu 12 / menu 18 aksi view (throttle.write) |
| 95 | `POST` | `/golongan` | `golongan.store` | `App\Http\Controllers\GolonganController@store` | `web, auth, menu.access, throttle.write` | Menu Golongan Konsumen [8] / menu 12 / menu 18 aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 96 | `PUT\|PATCH` | `/golongan/{golongan}` | `golongan.update` | `App\Http\Controllers\GolonganController@update` | `web, auth, menu.access, throttle.write` | Menu Golongan Konsumen [8] / menu 12 / menu 18 aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 97 | `DELETE` | `/golongan/{golongan}` | `golongan.destroy` | `App\Http\Controllers\GolonganController@destroy` | `web, auth, menu.access, throttle.write` | Menu Golongan Konsumen [8] / menu 12 / menu 18 aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 98 | `GET\|HEAD` | `/gudang` | `gudang.index` | `App\Http\Controllers\GudangController@index` | `web, auth, menu.access, throttle.write` | Menu Gudang [33] aksi view (throttle.write) |
| 99 | `POST` | `/gudang` | `gudang.store` | `App\Http\Controllers\GudangController@store` | `web, auth, menu.access, throttle.write` | Menu Gudang [33] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 100 | `PUT\|PATCH` | `/gudang/{gudang}` | `gudang.update` | `App\Http\Controllers\GudangController@update` | `web, auth, menu.access, throttle.write` | Menu Gudang [33] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 101 | `DELETE` | `/gudang/{gudang}` | `gudang.destroy` | `App\Http\Controllers\GudangController@destroy` | `web, auth, menu.access, throttle.write` | Menu Gudang [33] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 102 | `GET\|HEAD` | `/harga-promo` | `harga-promo.index` | `App\Http\Controllers\HargaPromoController@index` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Harga Promo [28] aksi view (throttle.write) |
| 103 | `POST` | `/harga-promo` | `harga-promo.store` | `App\Http\Controllers\HargaPromoController@store` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Harga Promo [28] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 104 | `PUT` | `/harga-promo/{id}` | `harga-promo.update` | `App\Http\Controllers\HargaPromoController@update` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Harga Promo [28] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 105 | `DELETE` | `/harga-promo/{id}` | `harga-promo.destroy` | `App\Http\Controllers\HargaPromoController@destroy` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Harga Promo [28] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 106 | `PATCH` | `/harga-promo/{id}/toggle` | `harga-promo.toggle` | `App\Http\Controllers\HargaPromoController@toggleStatus` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Harga Promo [28] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 107 | `GET\|HEAD` | `/harga-siap-cetak` | `harga-siap-cetak.index` | `App\Http\Controllers\HargaSiapCetakController@index` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Setting Harga [14] aksi view (throttle.write) |
| 108 | `GET\|HEAD` | `/harga-siap-cetak/{idProduk}` | `harga-siap-cetak.tampil` | `App\Http\Controllers\HargaSiapCetakController@tampil` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Setting Harga [14] aksi view (throttle.write) |
| 109 | `POST` | `/harga-siap-cetak/{idProduk}` | `harga-siap-cetak.simpan` | `App\Http\Controllers\HargaSiapCetakController@simpan` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Setting Harga [14] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 110 | `GET\|HEAD` | `/jasa` | `jasa.index` | `App\Http\Controllers\JasaController@index` | `web, auth, menu.access, throttle.write` | Menu Jasa [32] aksi view (throttle.write) |
| 111 | `POST` | `/jasa` | `jasa.store` | `App\Http\Controllers\JasaController@store` | `web, auth, menu.access, throttle.write` | Menu Jasa [32] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 112 | `PATCH` | `/jasa-harga/{id}` | `jasa.harga.update` | `App\Http\Controllers\JasaHargaController@update` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Jasa [32] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 113 | `DELETE` | `/jasa-harga/{id}` | `jasa.harga.destroy` | `App\Http\Controllers\JasaHargaController@destroy` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Jasa [32] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 114 | `GET\|HEAD` | `/jasa-jahit` | `jasa-jahit.index` | `App\Http\Controllers\JasaJahitController@index` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi view (throttle.write) |
| 115 | `POST` | `/jasa-jahit` | `jasa-jahit.store` | `App\Http\Controllers\JasaJahitController@store` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 116 | `POST` | `/jasa-jahit/bayar` | `jasa-jahit.bayar` | `App\Http\Controllers\JasaJahitController@bayar` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 117 | `POST` | `/jasa-jahit/catat` | `jasa-jahit.catat.store` | `App\Http\Controllers\JasaJahitController@storeCatat` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 118 | `POST` | `/jasa-jahit/catat-jersey` | `jasa-jahit.catat-jersey.store` | `App\Http\Controllers\JasaJahitController@storeCatatJersey` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 119 | `DELETE` | `/jasa-jahit/catat/{id}` | `jasa-jahit.catat.destroy` | `App\Http\Controllers\JasaJahitController@destroyCatat` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 120 | `GET\|HEAD` | `/jasa-jahit/jersey/{id}/rincian` | `jasa-jahit.jersey.rincian` | `App\Http\Controllers\JasaJahitController@rincianJersey` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi view (throttle.write) |
| 121 | `POST` | `/jasa-jahit/penjahit` | `jasa-jahit.penjahit.store` | `App\Http\Controllers\JasaJahitController@storePenjahit` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 122 | `PUT` | `/jasa-jahit/penjahit/{id}` | `jasa-jahit.penjahit.update` | `App\Http\Controllers\JasaJahitController@updatePenjahit` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 123 | `DELETE` | `/jasa-jahit/penjahit/{id}` | `jasa-jahit.penjahit.destroy` | `App\Http\Controllers\JasaJahitController@destroyPenjahit` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 124 | `PUT` | `/jasa-jahit/{id}` | `jasa-jahit.update` | `App\Http\Controllers\JasaJahitController@update` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 125 | `DELETE` | `/jasa-jahit/{id}` | `jasa-jahit.destroy` | `App\Http\Controllers\JasaJahitController@destroy` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 126 | `POST` | `/jasa/{id}/harga` | `jasa.harga.store` | `App\Http\Controllers\JasaHargaController@store` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Jasa [32] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 127 | `PUT\|PATCH` | `/jasa/{jasa}` | `jasa.update` | `App\Http\Controllers\JasaController@update` | `web, auth, menu.access, throttle.write` | Menu Jasa [32] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 128 | `DELETE` | `/jasa/{jasa}` | `jasa.destroy` | `App\Http\Controllers\JasaController@destroy` | `web, auth, menu.access, throttle.write` | Menu Jasa [32] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 129 | `GET\|HEAD` | `/jenis-bahan` | `jenis-bahan.index` | `App\Http\Controllers\JenisBahanController@index` | `web, auth, menu.access, throttle.write` | Menu Jenis Bahan [31] aksi view (throttle.write) |
| 130 | `POST` | `/jenis-bahan` | `jenis-bahan.store` | `App\Http\Controllers\JenisBahanController@store` | `web, auth, menu.access, throttle.write` | Menu Jenis Bahan [31] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 131 | `PUT\|PATCH` | `/jenis-bahan/{jenis_bahan}` | `jenis-bahan.update` | `App\Http\Controllers\JenisBahanController@update` | `web, auth, menu.access, throttle.write` | Menu Jenis Bahan [31] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 132 | `DELETE` | `/jenis-bahan/{jenis_bahan}` | `jenis-bahan.destroy` | `App\Http\Controllers\JenisBahanController@destroy` | `web, auth, menu.access, throttle.write` | Menu Jenis Bahan [31] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 133 | `GET\|HEAD` | `/jersey` | `jersey.orders.index` | `App\Http\Controllers\Jersey\JerseyOrderController@index` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view; Operator Desain ditolak (restrict.input-only) (throttle.write) |
| 134 | `POST` | `/jersey/cek-kelengkapan` | `jersey.orders.cek-kelengkapan` | `App\Http\Controllers\Jersey\JerseyOrderController@cekKelengkapan` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view; Owner (roles_baca_saja) ditolak (throttle.write) |
| 135 | `GET\|HEAD` | `/jersey/create` | `jersey.orders.create` | `App\Http\Controllers\Jersey\JerseyOrderController@create` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi add (throttle.write) |
| 136 | `GET\|HEAD` | `/jersey/keuangan` | `jersey.keuangan.index` | `App\Http\Controllers\Jersey\JerseyFinanceController@index` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi view (throttle.write) |
| 137 | `DELETE` | `/jersey/keuangan/bayar/{payment}` | `jersey.keuangan.bayar.destroy` | `App\Http\Controllers\Jersey\JerseyFinanceController@destroyPayment` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 138 | `POST` | `/jersey/keuangan/upload-bukti` | `jersey.keuangan.upload-bukti` | `App\Http\Controllers\Jersey\JerseyFinanceController@uploadBukti` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 139 | `POST` | `/jersey/keuangan/{order}/bayar` | `jersey.keuangan.bayar.store` | `App\Http\Controllers\Jersey\JerseyFinanceController@storePayment` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 140 | `GET\|HEAD` | `/jersey/master` | `jersey.master.index` | `App\Http\Controllers\Jersey\JerseyMasterController@index` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi view; dikecualikan_path: Kasir ditolak (throttle.write) |
| 141 | `POST` | `/jersey/master/categories` | `jersey.master.categories.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeCategory` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 142 | `PUT` | `/jersey/master/categories/{category}` | `jersey.master.categories.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateCategory` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 143 | `PATCH` | `/jersey/master/categories/{category}/toggle` | `jersey.master.categories.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleCategory` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 144 | `POST` | `/jersey/master/collar-types` | `jersey.master.collar-types.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeCollarType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 145 | `PUT` | `/jersey/master/collar-types/{collarType}` | `jersey.master.collar-types.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateCollarType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 146 | `PATCH` | `/jersey/master/collar-types/{collarType}/toggle` | `jersey.master.collar-types.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleCollarType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 147 | `POST` | `/jersey/master/collar-usage` | `jersey.master.collar-usage.save` | `App\Http\Controllers\Jersey\JerseyMasterController@saveCollarUsage` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 148 | `POST` | `/jersey/master/components` | `jersey.master.components.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeComponent` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 149 | `PUT` | `/jersey/master/components/{component}/scope` | `jersey.master.components.scope` | `App\Http\Controllers\Jersey\JerseyMasterController@updateComponentScope` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 150 | `PATCH` | `/jersey/master/components/{component}/toggle` | `jersey.master.components.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleComponent` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 151 | `POST` | `/jersey/master/designers` | `jersey.master.designers.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeDesigner` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 152 | `PUT` | `/jersey/master/designers/{designer}` | `jersey.master.designers.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateDesigner` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 153 | `PATCH` | `/jersey/master/designers/{designer}/toggle` | `jersey.master.designers.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleDesigner` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 154 | `DELETE` | `/jersey/master/entity/{entity}/{id}` | `jersey.master.entity.destroy` | `App\Http\Controllers\Jersey\JerseyMasterController@destroyMasterEntity` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi delete; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 155 | `POST` | `/jersey/master/materials` | `jersey.master.materials.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeMaterial` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 156 | `PUT` | `/jersey/master/materials/{material}` | `jersey.master.materials.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateMaterial` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 157 | `PATCH` | `/jersey/master/materials/{material}/bahan` | `jersey.master.materials.sinkron` | `App\Http\Controllers\Jersey\JerseyMasterController@sinkronMaterial` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 158 | `PATCH` | `/jersey/master/materials/{material}/toggle` | `jersey.master.materials.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleMaterial` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 159 | `POST` | `/jersey/master/price-settings` | `jersey.master.price-settings.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storePriceSetting` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 160 | `POST` | `/jersey/master/price-settings/bulk` | `jersey.master.price-settings.bulk` | `App\Http\Controllers\Jersey\JerseyMasterController@bulkPriceSettings` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 161 | `PUT` | `/jersey/master/price-settings/{priceSetting}` | `jersey.master.price-settings.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updatePriceSetting` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 162 | `DELETE` | `/jersey/master/price-settings/{priceSetting}` | `jersey.master.price-settings.destroy` | `App\Http\Controllers\Jersey\JerseyMasterController@destroyPriceSetting` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi delete; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 163 | `POST` | `/jersey/master/product-types` | `jersey.master.product-types.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeProductType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 164 | `PUT` | `/jersey/master/product-types/{productType}` | `jersey.master.product-types.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateProductType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 165 | `PATCH` | `/jersey/master/product-types/{productType}/toggle` | `jersey.master.product-types.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleProductType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 166 | `POST` | `/jersey/master/sizes` | `jersey.master.sizes.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeSize` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 167 | `PUT` | `/jersey/master/sizes/{size}` | `jersey.master.sizes.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateSize` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 168 | `PATCH` | `/jersey/master/sizes/{size}/toggle` | `jersey.master.sizes.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleSize` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 169 | `POST` | `/jersey/master/sleeve-types` | `jersey.master.sleeve-types.store` | `App\Http\Controllers\Jersey\JerseyMasterController@storeSleeveType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 170 | `PUT` | `/jersey/master/sleeve-types/{sleeveType}` | `jersey.master.sleeve-types.update` | `App\Http\Controllers\Jersey\JerseyMasterController@updateSleeveType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 171 | `PATCH` | `/jersey/master/sleeve-types/{sleeveType}/toggle` | `jersey.master.sleeve-types.toggle` | `App\Http\Controllers\Jersey\JerseyMasterController@toggleSleeveType` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi edit; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 172 | `POST` | `/jersey/master/sleeve-usage` | `jersey.master.sleeve-usage.save` | `App\Http\Controllers\Jersey\JerseyMasterController@saveSleeveUsage` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 173 | `POST` | `/jersey/master/usage` | `jersey.master.usage.save` | `App\Http\Controllers\Jersey\JerseyMasterController@saveUsage` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] aksi add; catatan: kecualikan_path (Kasir) hanya dicek middleware pada GET/HEAD - penegakan non-GET perlu verifikasi Fase 2; Owner (roles_baca_saja) ditolak (throttle.write) |
| 174 | `POST` | `/jersey/preview-harga` | `jersey.orders.preview-harga` | `App\Http\Controllers\Jersey\JerseyOrderController@previewHarga` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view; Owner (roles_baca_saja) ditolak (throttle.write) |
| 175 | `POST` | `/jersey/store` | `jersey.orders.store` | `App\Http\Controllers\Jersey\JerseyOrderController@store` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 176 | `POST` | `/jersey/upload-thumbnail` | `jersey.orders.upload-thumbnail` | `App\Http\Controllers\Jersey\JerseyOrderController@uploadThumbnail` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 177 | `GET\|HEAD` | `/jersey/{order}` | `jersey.orders.show` | `App\Http\Controllers\Jersey\JerseyOrderController@show` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view (throttle.write) |
| 178 | `PUT` | `/jersey/{order}` | `jersey.orders.update` | `App\Http\Controllers\Jersey\JerseyOrderController@update` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi edit; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 179 | `DELETE` | `/jersey/{order}` | `jersey.orders.destroy` | `App\Http\Controllers\Jersey\JerseyOrderController@destroy` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi delete; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 180 | `GET\|HEAD` | `/jersey/{order}/edit-lines` | `jersey.orders.edit-lines` | `App\Http\Controllers\Jersey\JerseyOrderController@editLines` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view; Operator Desain ditolak (restrict.input-only) (throttle.write) |
| 181 | `PUT` | `/jersey/{order}/lines` | `jersey.orders.update-lines` | `App\Http\Controllers\Jersey\JerseyOrderController@updateLines` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi edit; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 182 | `POST` | `/jersey/{order}/lines/susulan` | `jersey.orders.lines.susulan` | `App\Http\Controllers\Jersey\JerseyOrderController@storeLineSusulan` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi add; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 183 | `GET\|HEAD` | `/jersey/{order}/lines/{line}/spk` | `jersey.orders.lines.spk` | `App\Http\Controllers\Jersey\JerseyOrderController@printLine` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view (throttle.write) |
| 184 | `GET\|HEAD` | `/jersey/{order}/print/{format?}` | `jersey.orders.print` | `App\Http\Controllers\Jersey\JerseyOrderController@print` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view (throttle.write) |
| 185 | `GET\|HEAD` | `/jersey/{order}/spk` | `jersey.orders.spk-semua` | `App\Http\Controllers\Jersey\JerseyOrderController@printSpkSemua` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view (throttle.write) |
| 186 | `GET\|HEAD` | `/jersey/{order}/sublime-monitoring` | `jersey.orders.sublime-monitoring` | `App\Http\Controllers\Jersey\JerseyOrderController@sublimeMonitoring` | `web, auth, menu.access, throttle.write, throttle:polling` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi view (throttle:polling, throttle.write) |
| 187 | `POST` | `/jersey/{order}/sublime-usage` | `jersey.orders.sublime-usage` | `App\Http\Controllers\Jersey\JerseyOrderController@storeSublimeUsage` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 188 | `PUT` | `/jersey/{order}/sublime-usage/{usage}` | `jersey.orders.sublime-usage.update` | `App\Http\Controllers\Jersey\JerseyOrderController@updateSublimeUsage` | `web, auth, menu.access, throttle.write` | Menu Order Jersey / Data Master Jersey [38] / Order Jersey (Input Order) [42] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 189 | `GET\|HEAD` | `/kartu-stok` | `kartu-stok.index` | `App\Http\Controllers\KartuStokController@index` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi view (throttle.write) |
| 190 | `POST` | `/kartu-stok/adjustment` | `kartu-stok.adjustment` | `App\Http\Controllers\KartuStokController@storeAdjustment` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 191 | `GET\|HEAD` | `/kartu-stok/{id}` | `-` | `App\Http\Controllers\KartuStokController@detail` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] aksi view (throttle.write) |
| 192 | `GET\|HEAD` | `/karyawan` | `-` | `App\Http\Controllers\KaryawanController@index` | `web, auth, menu.access, throttle.write` | Menu Data Karyawan [5] aksi view (throttle.write) |
| 193 | `DELETE` | `/karyawan/delete/{id}` | `-` | `App\Http\Controllers\KaryawanController@destroy` | `web, auth, menu.access, throttle.write` | Menu Data Karyawan [5] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 194 | `POST` | `/karyawan/store` | `karyawan.store` | `App\Http\Controllers\KaryawanController@store` | `web, auth, menu.access, throttle.write` | Menu Data Karyawan [5] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 195 | `PUT` | `/karyawan/update/{id}` | `karyawan.update` | `App\Http\Controllers\KaryawanController@update` | `web, auth, menu.access, throttle.write` | Menu Data Karyawan [5] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 196 | `GET\|HEAD` | `/kas-kecil` | `kas-kecil.index` | `App\Http\Controllers\KasKecilController@index` | `web, auth, menu.access, throttle.write` | Menu Kas Kecil [39] aksi view (throttle.write) |
| 197 | `POST` | `/kas-kecil` | `kas-kecil.store` | `App\Http\Controllers\KasKecilController@store` | `web, auth, menu.access, throttle.write` | Menu Kas Kecil [39] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 198 | `POST` | `/kas-kecil/saldo-awal` | `kas-kecil.saldo-awal` | `App\Http\Controllers\KasKecilController@saldoAwal` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 199 | `POST` | `/kas-kecil/upload-bukti` | `kas-kecil.upload-bukti` | `App\Http\Controllers\KasKecilController@uploadBukti` | `web, auth, menu.access, throttle.write` | Menu Kas Kecil [39] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 200 | `DELETE` | `/kas-kecil/{kasKecil}` | `kas-kecil.destroy` | `App\Http\Controllers\KasKecilController@destroy` | `web, auth, menu.access, throttle.write` | Menu Kas Kecil [39] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 201 | `GET\|HEAD` | `/kasir/bayar-form/{id}` | `kasir.bayarForm` | `App\Http\Controllers\Kasir\KasirController@bayarForm` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 202 | `POST` | `/kasir/bayar/{idPembayaran}/koreksi-metode` | `kasir.bayar.koreksi-metode` | `App\Http\Controllers\Kasir\KasirController@koreksiMetodeBayar` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 203 | `GET\|HEAD` | `/kasir/check-pembayaran` | `kasir.` | `App\Http\Controllers\Kasir\KasirController@checkNewTransaction` | `web, auth, menu.access, throttle.write, throttle:polling` | Menu Kasir [16] aksi view (throttle:polling, throttle.write) |
| 204 | `GET\|HEAD` | `/kasir/closing-preview` | `kasir.preview-closing` | `App\Http\Controllers\Kasir\KasirController@previewClosing` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 205 | `POST` | `/kasir/closing-simpan` | `kasir.simpan-closing` | `App\Http\Controllers\Kasir\KasirController@simpanClosing` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 206 | `GET\|HEAD` | `/kasir/history/{id}` | `kasir.history` | `App\Http\Controllers\Kasir\KasirController@getHistory` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 207 | `POST` | `/kasir/kas-manual` | `kasir.kas-manual.store` | `App\Http\Controllers\Kasir\KasirController@storeKasManual` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 208 | `GET\|HEAD` | `/kasir/kelola-kas` | `kasir.kelola` | `App\Http\Controllers\Kasir\KasirController@kelolaKas` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 209 | `GET\|HEAD` | `/kasir/monitoring` | `kasir.index` | `App\Http\Controllers\Kasir\KasirController@index` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 210 | `GET\|HEAD` | `/kasir/print-closing/{id}/{format}` | `kasir.print-closing` | `App\Http\Controllers\Kasir\KasirController@printReport` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 211 | `GET\|HEAD` | `/kasir/print-opsi/{id}` | `kasir.print-opsi` | `App\Http\Controllers\Kasir\KasirController@printOpsi` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir [16] / Penjualan Barang [48] aksi view (throttle.write) |
| 212 | `POST` | `/kasir/proses-bayar` | `kasir.prosesBayar` | `App\Http\Controllers\Kasir\KasirController@prosesBayar` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 213 | `POST` | `/kasir/store-kas` | `kasir.store-kas` | `App\Http\Controllers\Kasir\KasirController@storeKas` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 214 | `POST` | `/kasir/terima/{id}` | `kasir.terimaTransaksi` | `App\Http\Controllers\Kasir\KasirController@terimaTransaksi` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 215 | `GET\|HEAD` | `/kasir/waiting-list` | `kasir.waiting` | `App\Http\Controllers\Kasir\KasirController@waitingList` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] aksi view (throttle.write) |
| 216 | `GET\|HEAD` | `/kategori` | `kategori.index` | `App\Http\Controllers\KategoriController@index` | `web, auth, menu.access, throttle.write` | Menu Kategori [15] aksi view (throttle.write) |
| 217 | `POST` | `/kategori` | `kategori.store` | `App\Http\Controllers\KategoriController@store` | `web, auth, menu.access, throttle.write` | Menu Kategori [15] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 218 | `GET\|HEAD` | `/kategori-kas-kecil` | `kategori-kas-kecil.index` | `App\Http\Controllers\KategoriKasKecilController@index` | `web, auth, menu.access, throttle.write` | Menu Kategori Kas Kecil [45] aksi view (throttle.write) |
| 219 | `POST` | `/kategori-kas-kecil` | `kategori-kas-kecil.store` | `App\Http\Controllers\KategoriKasKecilController@store` | `web, auth, menu.access, throttle.write` | Menu Kategori Kas Kecil [45] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 220 | `PUT\|PATCH` | `/kategori-kas-kecil/{kategori_kas_kecil}` | `kategori-kas-kecil.update` | `App\Http\Controllers\KategoriKasKecilController@update` | `web, auth, menu.access, throttle.write` | Menu Kategori Kas Kecil [45] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 221 | `DELETE` | `/kategori-kas-kecil/{kategori_kas_kecil}` | `kategori-kas-kecil.destroy` | `App\Http\Controllers\KategoriKasKecilController@destroy` | `web, auth, menu.access, throttle.write` | Menu Kategori Kas Kecil [45] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 222 | `PUT\|PATCH` | `/kategori/{kategori}` | `kategori.update` | `App\Http\Controllers\KategoriController@update` | `web, auth, menu.access, throttle.write` | Menu Kategori [15] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 223 | `DELETE` | `/kategori/{kategori}` | `kategori.destroy` | `App\Http\Controllers\KategoriController@destroy` | `web, auth, menu.access, throttle.write` | Menu Kategori [15] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 224 | `GET\|HEAD` | `/kedatangan-bahan` | `kedatangan-bahan.index` | `App\Http\Controllers\KedatanganBahanController@index` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi view (throttle.write) |
| 225 | `POST` | `/kedatangan-bahan` | `kedatangan-bahan.store` | `App\Http\Controllers\KedatanganBahanController@store` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 226 | `POST` | `/kedatangan-bahan/bulk/delete` | `kedatangan-bahan.bulk-delete` | `App\Http\Controllers\KedatanganBahanController@bulkDelete` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 227 | `GET\|HEAD` | `/kedatangan-bahan/create` | `kedatangan-bahan.create` | `App\Http\Controllers\KedatanganBahanController@create` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi add (throttle.write) |
| 228 | `PATCH` | `/kedatangan-bahan/validate/{id}` | `kedatangan-bahan.validate` | `App\Http\Controllers\KedatanganBahanController@validateStatus` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 229 | `PUT\|PATCH` | `/kedatangan-bahan/{kedatangan_bahan}` | `kedatangan-bahan.update` | `App\Http\Controllers\KedatanganBahanController@update` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 230 | `DELETE` | `/kedatangan-bahan/{kedatangan_bahan}` | `kedatangan-bahan.destroy` | `App\Http\Controllers\KedatanganBahanController@destroy` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 231 | `GET\|HEAD` | `/kedatangan-bahan/{kedatangan_bahan}/edit` | `kedatangan-bahan.edit` | `App\Http\Controllers\KedatanganBahanController@edit` | `web, auth, menu.access, throttle.write` | Menu Kedatangan Bahan [17] aksi edit (throttle.write) |
| 232 | `GET\|HEAD` | `/konsumen` | `konsumen.index` | `App\Http\Controllers\KonsumenController@index` | `web, auth, menu.access, throttle.write` | Menu Data Konsumen [7] aksi view (throttle.write) |
| 233 | `POST` | `/konsumen` | `konsumen.store` | `App\Http\Controllers\KonsumenController@store` | `web, auth, menu.access, throttle.write` | Menu Data Konsumen [7] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 234 | `GET\|HEAD` | `/konsumen-deposit` | `konsumen-deposit.index` | `App\Http\Controllers\KonsumenDepositController@index` | `web, auth, menu.access, throttle.write` | Menu Deposit Konsumen [34] aksi view (throttle.write) |
| 235 | `POST` | `/konsumen-deposit` | `konsumen-deposit.store` | `App\Http\Controllers\KonsumenDepositController@store` | `web, auth, menu.access, throttle.write` | Menu Deposit Konsumen [34] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 236 | `POST` | `/konsumen-deposit/kembalikan` | `konsumen-deposit.kembalikan` | `App\Http\Controllers\KonsumenDepositController@kembalikan` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 237 | `GET\|HEAD` | `/konsumen/cek-duplikat` | `konsumen.cek-duplikat` | `App\Http\Controllers\KonsumenController@cekDuplikat` | `web, auth, menu.access, throttle.write` | Menu Data Konsumen [7] aksi view (throttle.write) |
| 238 | `GET\|HEAD` | `/konsumen/search-ajax` | `konsumen.search-ajax` | `App\Http\Controllers\KonsumenController@searchAjax` | `web, auth, menu.access, throttle.write` | Menu Data Konsumen [7] aksi view (throttle.write) |
| 239 | `POST` | `/konsumen/store-ajax` | `-` | `App\Http\Controllers\KonsumenController@storeAjax` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 240 | `GET\|HEAD` | `/konsumen/{id}/timeline` | `konsumen.timeline` | `App\Http\Controllers\KonsumenTimelineController@show` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Data Konsumen [7] aksi view (throttle.write) |
| 241 | `PUT\|PATCH` | `/konsumen/{konsuman}` | `konsumen.update` | `App\Http\Controllers\KonsumenController@update` | `web, auth, menu.access, throttle.write` | Menu Data Konsumen [7] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 242 | `DELETE` | `/konsumen/{konsuman}` | `konsumen.destroy` | `App\Http\Controllers\KonsumenController@destroy` | `web, auth, menu.access, throttle.write` | Menu Data Konsumen [7] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 243 | `GET\|HEAD` | `/lacak-nota` | `lacak.form` | `App\Http\Controllers\LacakNotaController@form` | `web, throttle:20,1` | Publik (tanpa auth) |
| 244 | `POST` | `/lacak-nota` | `lacak.cari` | `App\Http\Controllers\LacakNotaController@cari` | `web, throttle:10,1` | Publik (tanpa auth) |
| 245 | `GET\|HEAD` | `/landing-page` | `landing-page.public` | `App\Http\Controllers\LandingPageBuilderController@publicLandingPage` | `web` | Publik (tanpa auth) |
| 246 | `GET\|HEAD` | `/laporan/belanja-bahan` | `laporan.belanja-bahan` | `App\Http\Controllers\LaporanController@belanjaBahan` | `web, auth, menu.access, throttle.write` | Menu Laporan Belanja Bahan [40] aksi view (throttle.write) |
| 247 | `GET\|HEAD` | `/laporan/biaya-desain` | `laporan.biaya-desain` | `App\Http\Controllers\DesainerKomisiController@laporan` | `web, auth, menu.access, throttle.write` | Menu Laporan Biaya Desain [65] aksi view (throttle.write) |
| 248 | `POST` | `/laporan/biaya-desain/bayar` | `laporan.biaya-desain.bayar` | `App\Http\Controllers\DesainerKomisiController@bayar` | `web, auth, menu.access, throttle.write` | Menu Laporan Biaya Desain [65] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 249 | `GET\|HEAD` | `/laporan/biaya-tinta` | `laporan.biaya-tinta` | `App\Http\Controllers\AnalisisController@biayaTinta` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi view (throttle.write) |
| 250 | `POST` | `/laporan/biaya-tinta/pengaturan` | `laporan.biaya-tinta.simpan` | `App\Http\Controllers\AnalisisController@simpanPemakaianTinta` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 251 | `DELETE` | `/laporan/biaya-tinta/pengaturan/{id}` | `laporan.biaya-tinta.hapus` | `App\Http\Controllers\AnalisisController@hapusPemakaianTinta` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 252 | `GET\|HEAD` | `/laporan/evaluasi-master` | `laporan.evaluasi-master` | `App\Http\Controllers\LembarEvaluasiController@index` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi view (throttle.write) |
| 253 | `GET\|HEAD` | `/laporan/hpp` | `laporan.hpp` | `App\Http\Controllers\LaporanController@hpp` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi view (throttle.write) |
| 254 | `GET\|HEAD` | `/laporan/hutang` | `laporan.hutang` | `App\Http\Controllers\LaporanController@hutang` | `web, auth, menu.access, throttle.write` | Menu Laporan Belanja Bahan [40] aksi view (throttle.write) |
| 255 | `GET\|HEAD` | `/laporan/job-costing` | `laporan.job-costing` | `App\Http\Controllers\LaporanController@jobCosting` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi view (throttle.write) |
| 256 | `GET\|HEAD` | `/laporan/kas` | `laporan.kas` | `App\Http\Controllers\LaporanController@kas` | `web, auth, menu.access, throttle.write` | Menu Laporan Kas [29] aksi view (throttle.write) |
| 257 | `GET\|HEAD` | `/laporan/kas/gerbang` | `laporan.kas.gerbang` | `App\Http\Controllers\GerbangLaporanClosingController@create` | `web, auth, menu.access, throttle.write` | Menu Kasir [16] / Laporan Kas [29] aksi view (throttle.write) |
| 258 | `POST` | `/laporan/kas/gerbang` | `laporan.kas.gerbang.buka` | `App\Http\Controllers\GerbangLaporanClosingController@unlock` | `web, auth, menu.access, throttle.write, throttle:10,1` | Menu Kasir [16] / Laporan Kas [29] aksi view; Owner (roles_baca_saja) ditolak (throttle.write, throttle:10,1) |
| 259 | `GET\|HEAD` | `/laporan/kebocoran-tagihan` | `laporan.kebocoran-tagihan` | `App\Http\Controllers\LaporanController@kebocoranTagihan` | `web, auth, menu.access, throttle.write` | Menu Audit Bulanan Owner [60] aksi view (throttle.write) |
| 260 | `GET\|HEAD` | `/laporan/order` | `laporan.order` | `App\Http\Controllers\LaporanController@order` | `web, auth, menu.access, throttle.write` | Menu Laporan Order [25] aksi view (throttle.write) |
| 261 | `GET\|HEAD` | `/laporan/order-jersey` | `laporan.order-jersey` | `App\Http\Controllers\LaporanController@orderJersey` | `web, auth, menu.access, throttle.write` | Menu Laporan Order Jersey [43] aksi view (throttle.write) |
| 262 | `GET\|HEAD` | `/laporan/pemakaian-bahan` | `laporan.pemakaian-bahan` | `App\Http\Controllers\AnalisisController@pemakaianBahan` | `web, auth, menu.access, throttle.write` | Menu Laporan Stok Bahan Baku [46] aksi view (throttle.write) |
| 263 | `GET\|HEAD` | `/laporan/pemasukan` | `laporan.pemasukan` | `App\Http\Controllers\LaporanController@pemasukan` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] aksi view (throttle.write) |
| 264 | `GET\|HEAD` | `/laporan/pemasukan-pengeluaran` | `laporan.pemasukan-pengeluaran` | `App\Http\Controllers\LaporanController@pemasukanPengeluaran` | `web, auth, menu.access, throttle.write` | Menu Laporan Pemasukan [68] / Laporan Pengeluaran [69] aksi view (throttle.write) |
| 265 | `GET\|HEAD` | `/laporan/pengeluaran` | `laporan.pengeluaran` | `App\Http\Controllers\LaporanController@pengeluaran` | `web, auth, menu.access, throttle.write` | Menu Laporan Pengeluaran [69] aksi view (throttle.write) |
| 266 | `GET\|HEAD` | `/laporan/piutang` | `laporan.piutang` | `App\Http\Controllers\LaporanController@piutang` | `web, auth, menu.access, throttle.write` | Menu Laporan Piutang [44] aksi view (throttle.write) |
| 267 | `POST` | `/laporan/piutang/wa-template` | `laporan.piutang.wa-template` | `App\Http\Controllers\LaporanController@simpanWaTemplate` | `web, auth, menu.access, throttle.write` | Menu Laporan Piutang [44] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 268 | `GET\|HEAD` | `/laporan/produksi` | `laporan.produksi` | `App\Http\Controllers\LaporanController@produksi` | `web, auth, menu.access, throttle.write` | Menu Laporan Produksi [26] aksi view (throttle.write) |
| 269 | `GET\|HEAD` | `/laporan/profitabilitas` | `laporan.profitabilitas` | `App\Http\Controllers\AnalisisController@profitabilitas` | `web, auth, menu.access, throttle.write` | Menu Laporan HPP & Margin [47] aksi view (throttle.write) |
| 270 | `GET\|HEAD` | `/laporan/restock` | `laporan.restock` | `App\Http\Controllers\LaporanController@restock` | `web, auth, menu.access, throttle.write` | 403 fail-closed (path belum dipetakan di menu_access) (throttle.write) |
| 271 | `GET\|HEAD` | `/laporan/stok-bahan` | `laporan.stok-bahan` | `App\Http\Controllers\LaporanController@stokBahan` | `web, auth, menu.access, throttle.write` | Menu Laporan Stok Bahan Baku [46] aksi view (throttle.write) |
| 272 | `GET\|HEAD` | `/log-aktivitas` | `audit-log.index` | `App\Http\Controllers\AuditLogController@index` | `web, auth, menu.access, throttle.write` | Menu Audit Bulanan Owner [60] / Log Aktivitas [49] aksi view (throttle.write) |
| 273 | `GET\|HEAD` | `/log-aplikasi` | `log-aplikasi.index` | `App\Http\Controllers\LogAplikasiController@index` | `web, auth, menu.access, throttle.write` | Menu Audit Bulanan Owner [60] aksi view (throttle.write) |
| 274 | `POST` | `/login` | `-` | `App\Http\Controllers\AuthController@login` | `web, throttle:login` | Publik (tanpa auth) |
| 275 | `POST` | `/logout` | `logout` | `App\Http\Controllers\AuthController@logout` | `web, auth` | Semua user login |
| 276 | `GET\|HEAD` | `/manifest.webmanifest` | `pwa.manifest` | `App\Http\Controllers\PwaController@manifest` | `web` | Publik (tanpa auth) |
| 277 | `GET\|HEAD` | `/masuk` | `login` | `App\Http\Controllers\AuthController@formLogin` | `web` | Publik (tanpa auth) |
| 278 | `GET\|HEAD` | `/menu-editor` | `menu-editor.index` | `App\Http\Controllers\MenuEditorController@index` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 279 | `POST` | `/menu-editor` | `menu-editor.update` | `App\Http\Controllers\MenuEditorController@update` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 280 | `POST` | `/menu-editor/tambah` | `menu-editor.store` | `App\Http\Controllers\MenuEditorController@store` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 281 | `DELETE` | `/menu-editor/{id}` | `menu-editor.destroy` | `App\Http\Controllers\MenuEditorController@destroy` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 282 | `GET\|HEAD` | `/merk` | `merk.index` | `App\Http\Controllers\MerkController@index` | `web, auth, menu.access, throttle.write` | Menu Merk [30] aksi view (throttle.write) |
| 283 | `POST` | `/merk` | `merk.store` | `App\Http\Controllers\MerkController@store` | `web, auth, menu.access, throttle.write` | Menu Merk [30] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 284 | `PUT\|PATCH` | `/merk/{merk}` | `merk.update` | `App\Http\Controllers\MerkController@update` | `web, auth, menu.access, throttle.write` | Menu Merk [30] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 285 | `DELETE` | `/merk/{merk}` | `merk.destroy` | `App\Http\Controllers\MerkController@destroy` | `web, auth, menu.access, throttle.write` | Menu Merk [30] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 286 | `GET\|HEAD` | `/mesin` | `mesin.index` | `App\Http\Controllers\MesinController@index` | `web, auth, menu.access, throttle.write` | Menu Mesin [27] aksi view (throttle.write) |
| 287 | `POST` | `/mesin` | `mesin.store` | `App\Http\Controllers\MesinController@store` | `web, auth, menu.access, throttle.write` | Menu Mesin [27] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 288 | `PUT\|PATCH` | `/mesin/{mesin}` | `mesin.update` | `App\Http\Controllers\MesinController@update` | `web, auth, menu.access, throttle.write` | Menu Mesin [27] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 289 | `DELETE` | `/mesin/{mesin}` | `mesin.destroy` | `App\Http\Controllers\MesinController@destroy` | `web, auth, menu.access, throttle.write` | Menu Mesin [27] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 290 | `GET\|HEAD` | `/monitoring-cetak` | `monitoring-cetak.index` | `App\Http\Controllers\MonitoringCetakController@index` | `web, auth, menu.access, throttle.write` | Menu SPK [22] / Kasir Utama (Input Order) [41] / Order Jersey (Input Order) [42] aksi view (throttle.write) |
| 291 | `GET\|HEAD` | `/monitoring-cetak/agent-bundle/{mesin}` | `monitoring-cetak.agent-bundle` | `App\Http\Controllers\MonitoringCetakController@agentBundle` | `web, auth, menu.access, throttle.write` | Menu SPK [22] / Kasir Utama (Input Order) [41] / Order Jersey (Input Order) [42] aksi view (throttle.write) |
| 292 | `GET\|HEAD` | `/monitoring-cetak/status` | `monitoring-cetak.status` | `App\Http\Controllers\MonitoringCetakController@status` | `web, auth, menu.access, throttle.write, throttle:polling` | Menu SPK [22] / Kasir Utama (Input Order) [41] / Order Jersey (Input Order) [42] aksi view (throttle:polling, throttle.write) |
| 293 | `GET\|HEAD` | `/pembelian-bahan` | `pembelian-bahan.index` | `App\Http\Controllers\PembelianBahanController@index` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi view (throttle.write) |
| 294 | `POST` | `/pembelian-bahan` | `pembelian-bahan.store` | `App\Http\Controllers\PembelianBahanController@store` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 295 | `POST` | `/pembelian-bahan/bayar-supplier/{idSupplier}` | `pembelian.bayar-supplier` | `App\Http\Controllers\PembelianBahanController@bayarSupplier` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 296 | `POST` | `/pembelian-bahan/bulk-delete` | `pembelian-bahan.bulk-delete` | `App\Http\Controllers\PembelianBahanController@bulkDelete` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 297 | `GET\|HEAD` | `/pembelian-bahan/create` | `pembelian-bahan.create` | `App\Http\Controllers\PembelianBahanController@create` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi add (throttle.write) |
| 298 | `GET\|HEAD` | `/pembelian-bahan/kedatangan-detail` | `pembelian-bahan.kedatangan-detail` | `App\Http\Controllers\PembelianBahanController@kedatanganDetail` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi view (throttle.write) |
| 299 | `GET\|HEAD` | `/pembelian-bahan/pelunasan-info` | `pembelian.pelunasan-info` | `App\Http\Controllers\PembelianBahanController@pelunasanInfo` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi view (throttle.write) |
| 300 | `POST\|PATCH` | `/pembelian-bahan/pelunasan/{id}` | `pembelian.pelunasan` | `App\Http\Controllers\PembelianBahanController@pelunasan` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 301 | `POST` | `/pembelian-bahan/pembayaran/{idPembayaran}/void` | `pembelian.void-pembayaran` | `App\Http\Controllers\PembelianBahanController@ajukanVoidPembayaran` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 302 | `GET\|HEAD` | `/pembelian-bahan/{id}/cetak/{format?}` | `pembelian-bahan.cetak` | `App\Http\Controllers\PembelianBahanController@cetak` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi view (throttle.write) |
| 303 | `GET\|HEAD` | `/pembelian-bahan/{pembelian_bahan}` | `pembelian-bahan.show` | `App\Http\Controllers\PembelianBahanController@show` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi view (throttle.write) |
| 304 | `PUT\|PATCH` | `/pembelian-bahan/{pembelian_bahan}` | `pembelian-bahan.update` | `App\Http\Controllers\PembelianBahanController@update` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 305 | `DELETE` | `/pembelian-bahan/{pembelian_bahan}` | `pembelian-bahan.destroy` | `App\Http\Controllers\PembelianBahanController@destroy` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 306 | `GET\|HEAD` | `/pembelian-bahan/{pembelian_bahan}/edit` | `pembelian-bahan.edit` | `App\Http\Controllers\PembelianBahanController@edit` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] aksi edit (throttle.write) |
| 307 | `GET\|HEAD` | `/pengaturan-aplikasi` | `pengaturan-aplikasi.edit` | `App\Http\Controllers\SettingAplikasiController@edit` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi view (throttle.write) |
| 308 | `POST` | `/pengaturan-aplikasi` | `pengaturan-aplikasi.update` | `App\Http\Controllers\SettingAplikasiController@update` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 309 | `GET\|HEAD` | `/pengaturan-aplikasi/preview-nota` | `pengaturan-aplikasi.preview-nota` | `App\Http\Controllers\SettingAplikasiController@previewNota` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi view (throttle.write) |
| 310 | `GET\|HEAD` | `/pengaturan-aplikasi/tema` | `pengaturan-aplikasi.tema.index` | `App\Http\Controllers\BrandThemeController@index` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 311 | `POST` | `/pengaturan-aplikasi/tema` | `pengaturan-aplikasi.tema.update` | `App\Http\Controllers\BrandThemeController@update` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 312 | `GET\|HEAD` | `/pengaturan-aplikasi/topbar` | `pengaturan-aplikasi.topbar.index` | `App\Http\Controllers\PengaturanTopbarController@index` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 313 | `POST` | `/pengaturan-aplikasi/topbar` | `pengaturan-aplikasi.topbar.update` | `App\Http\Controllers\PengaturanTopbarController@update` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 314 | `GET\|HEAD` | `/pengaturan-desainer` | `desainer.pengaturan` | `App\Http\Controllers\DesainerKomisiController@pengaturan` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 315 | `POST` | `/pengaturan-desainer/anggota/{idUser}` | `desainer.anggota` | `App\Http\Controllers\DesainerKomisiController@tetapkanKelas` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 316 | `POST` | `/pengaturan-desainer/kelas` | `desainer.kelas.store` | `App\Http\Controllers\DesainerKomisiController@simpanKelas` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 317 | `PUT` | `/pengaturan-desainer/kelas/{id}` | `desainer.kelas.update` | `App\Http\Controllers\DesainerKomisiController@updateKelas` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 318 | `DELETE` | `/pengaturan-desainer/kelas/{id}` | `desainer.kelas.destroy` | `App\Http\Controllers\DesainerKomisiController@hapusKelas` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 319 | `GET\|HEAD` | `/pengaturan-jam-kerja` | `jam-kerja.index` | `App\Http\Controllers\JamKerjaController@index` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] / Jam Kerja [63] aksi view (throttle.write) |
| 320 | `POST` | `/pengaturan-jam-kerja` | `jam-kerja.update` | `App\Http\Controllers\JamKerjaController@update` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] / Jam Kerja [63] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 321 | `GET\|HEAD` | `/pengaturan-tarif-listrik` | `tarif-listrik.index` | `App\Http\Controllers\TarifListrikDivisiController@index` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi view (throttle.write) |
| 322 | `POST` | `/pengaturan-tarif-listrik` | `tarif-listrik.update` | `App\Http\Controllers\TarifListrikDivisiController@update` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 323 | `POST` | `/pengaturan-tarif-listrik/impor` | `tarif-listrik.impor` | `App\Http\Controllers\TarifListrikDivisiController@impor` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 324 | `POST` | `/pengaturan-tarif-listrik/mesin` | `tarif-listrik.mesin.simpan` | `App\Http\Controllers\TarifListrikDivisiController@simpanMesinTitik` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 325 | `POST` | `/pengaturan-tarif-listrik/mesin/gabung` | `tarif-listrik.mesin.gabung` | `App\Http\Controllers\TarifListrikDivisiController@gabungMesin` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 326 | `POST` | `/pengaturan-tarif-listrik/overhead` | `tarif-listrik.overhead.simpan` | `App\Http\Controllers\TarifListrikDivisiController@simpanOverhead` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 327 | `POST` | `/pengaturan-tarif-listrik/overhead/hapus` | `tarif-listrik.overhead.hapus` | `App\Http\Controllers\TarifListrikDivisiController@hapusOverhead` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 328 | `POST` | `/pengaturan-tarif-listrik/overhead/tambah` | `tarif-listrik.overhead.tambah` | `App\Http\Controllers\TarifListrikDivisiController@tambahOverhead` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 329 | `POST` | `/pengaturan-tarif-listrik/titik` | `tarif-listrik.titik.simpan` | `App\Http\Controllers\TarifListrikDivisiController@simpanTitik` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 330 | `POST` | `/pengaturan-tarif-listrik/titik/hapus` | `tarif-listrik.titik.hapus` | `App\Http\Controllers\TarifListrikDivisiController@hapusTitik` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 331 | `POST` | `/pengaturan-tarif-listrik/titik/tambah` | `tarif-listrik.titik.tambah` | `App\Http\Controllers\TarifListrikDivisiController@tambahTitik` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 332 | `POST` | `/pengaturan-tarif-listrik/titik/terapkan` | `tarif-listrik.titik.terapkan` | `App\Http\Controllers\TarifListrikDivisiController@terapkanTitik` | `web, auth, menu.access, throttle.write` | Menu Pengaturan Aplikasi [37] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 333 | `GET\|HEAD` | `/penjualan-barang` | `penjualan-barang.create` | `App\Http\Controllers\PenjualanBarangController@create` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Penjualan Barang [48] aksi view (throttle.write) |
| 334 | `POST` | `/penjualan-barang/store` | `penjualan-barang.store` | `App\Http\Controllers\PenjualanBarangController@store` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Penjualan Barang [48] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 335 | `GET\|HEAD` | `/penjualan/edit-nota/approval` | `penjualan.edit-approval` | `App\Http\Controllers\PenjualanController@editApprovalIndex` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] aksi view (throttle.write) |
| 336 | `POST` | `/penjualan/edit-nota/{id}/apply` | `penjualan.edit-apply` | `App\Http\Controllers\PenjualanController@applyApprovedEdit` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 337 | `PATCH` | `/penjualan/edit-nota/{id}/approve` | `penjualan.edit-approve` | `App\Http\Controllers\PenjualanController@approveEditNota` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 338 | `PATCH` | `/penjualan/edit-nota/{id}/reject` | `penjualan.edit-reject` | `App\Http\Controllers\PenjualanController@rejectEditNota` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 339 | `GET\|HEAD` | `/penjualan/kasir` | `penjualan.create` | `App\Http\Controllers\PenjualanController@create` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 340 | `GET\|HEAD` | `/penjualan/riwayat` | `penjualan.riwayat` | `App\Http\Controllers\PenjualanController@riwayat` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Riwayat Nota [61] aksi view (throttle.write) |
| 341 | `POST` | `/penjualan/store` | `penjualan.store` | `App\Http\Controllers\PenjualanController@store` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 342 | `POST` | `/penjualan/upload-thumbnail` | `penjualan.upload-thumbnail` | `App\Http\Controllers\PenjualanController@uploadThumbnail` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 343 | `GET\|HEAD` | `/penjualan/{id}` | `penjualan.show` | `App\Http\Controllers\PenjualanController@show` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi view (throttle.write) |
| 344 | `POST` | `/penjualan/{id}/batalkan-item` | `penjualan.batalkan-item` | `App\Http\Controllers\PenjualanController@batalkanItemTertentu` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 345 | `PATCH` | `/penjualan/{id}/batalkan-nota` | `penjualan.batalkan-nota` | `App\Http\Controllers\PenjualanController@batalkanNota` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi edit; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 346 | `POST` | `/penjualan/{id}/edit-langsung` | `penjualan.edit-langsung` | `App\Http\Controllers\PenjualanController@editLangsung` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 347 | `POST` | `/penjualan/{id}/request-edit` | `penjualan.request-edit` | `App\Http\Controllers\PenjualanController@requestEditNota` | `web, auth, menu.access, throttle.write, restrict.input-only` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Operator Desain ditolak (restrict.input-only); Owner (roles_baca_saja) ditolak (throttle.write) |
| 348 | `POST` | `/penjualan/{id}/tambah-item` | `penjualan.tambah-item` | `App\Http\Controllers\PenjualanController@tambahItemSusulan` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 349 | `POST` | `/penjualan/{id}/update-item` | `penjualan.update-item` | `App\Http\Controllers\PenjualanController@updateItemNota` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 350 | `GET\|HEAD` | `/platform-belanja` | `platform-belanja.index` | `App\Http\Controllers\PlatformBelanjaController@index` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] / Platform Belanja Online [62] aksi view (throttle.write) |
| 351 | `POST` | `/platform-belanja` | `platform-belanja.store` | `App\Http\Controllers\PlatformBelanjaController@store` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] / Platform Belanja Online [62] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 352 | `PUT` | `/platform-belanja/{id}` | `platform-belanja.update` | `App\Http\Controllers\PlatformBelanjaController@update` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] / Platform Belanja Online [62] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 353 | `DELETE` | `/platform-belanja/{id}` | `platform-belanja.destroy` | `App\Http\Controllers\PlatformBelanjaController@destroy` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] / Platform Belanja Online [62] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 354 | `PATCH` | `/platform-belanja/{id}/toggle` | `platform-belanja.toggle` | `App\Http\Controllers\PlatformBelanjaController@toggle` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] / Platform Belanja Online [62] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 355 | `GET\|HEAD` | `/postingan` | `postingan.index` | `App\Http\Controllers\PostinganController@index` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi view (throttle.write) |
| 356 | `POST` | `/postingan` | `postingan.store` | `App\Http\Controllers\PostinganController@store` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 357 | `GET\|HEAD` | `/postingan/create` | `postingan.create` | `App\Http\Controllers\PostinganController@create` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi add (throttle.write) |
| 358 | `POST` | `/postingan/unggah-gambar` | `postingan.unggah` | `App\Http\Controllers\PostinganController@unggahGambar` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 359 | `PUT` | `/postingan/{id}` | `postingan.update` | `App\Http\Controllers\PostinganController@update` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 360 | `DELETE` | `/postingan/{id}` | `postingan.destroy` | `App\Http\Controllers\PostinganController@destroy` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 361 | `GET\|HEAD` | `/postingan/{id}/edit` | `postingan.edit` | `App\Http\Controllers\PostinganController@edit` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi edit (throttle.write) |
| 362 | `GET\|HEAD` | `/postingan/{slug}` | `postingan.show` | `App\Http\Controllers\PostinganController@show` | `web, auth, menu.access, throttle.write` | Menu Info & Panduan [67] aksi view (throttle.write) |
| 363 | `GET\|HEAD` | `/produk` | `produk.index` | `App\Http\Controllers\ProdukController@index` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi view (throttle.write) |
| 364 | `POST` | `/produk` | `produk.store` | `App\Http\Controllers\ProdukController@store` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 365 | `GET\|HEAD` | `/produk/{id}` | `-` | `App\Http\Controllers\ProdukController@show` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi view (throttle.write) |
| 366 | `PATCH` | `/produk/{id}/toggle-status` | `produk.toggle-status` | `App\Http\Controllers\ProdukController@toggleStatus` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 367 | `GET\|HEAD` | `/produk/{produk}` | `produk.show` | `App\Http\Controllers\ProdukController@show` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi view (throttle.write) |
| 368 | `PUT\|PATCH` | `/produk/{produk}` | `produk.update` | `App\Http\Controllers\ProdukController@update` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 369 | `DELETE` | `/produk/{produk}` | `produk.destroy` | `App\Http\Controllers\ProdukController@destroy` | `web, auth, menu.access, throttle.write` | Menu Produk [13] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 370 | `GET\|HEAD` | `/produksi` | `produksi.index` | `App\Http\Controllers\ProduksiController@index` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi view (throttle.write) |
| 371 | `GET\|HEAD` | `/produksi/cek-antrian-baru` | `produksi.cek-antrian-baru` | `App\Http\Controllers\ProduksiController@cekAntrianBaru` | `web, auth, menu.access, throttle.write, throttle:polling` | Menu Produksi [23] aksi view (throttle:polling, throttle.write) |
| 372 | `POST` | `/produksi/pemakaian-bersama` | `produksi.pemakaian-bersama` | `App\Http\Controllers\ProduksiController@pemakaianBersama` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 373 | `GET\|HEAD` | `/produksi/{id}/bahan` | `produksi.bahan-data` | `App\Http\Controllers\ProduksiController@dataBahanAktual` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi view (throttle.write) |
| 374 | `PATCH` | `/produksi/{id}/bahan-aktual` | `produksi.bahan-aktual` | `App\Http\Controllers\ProduksiController@simpanBahanAktual` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 375 | `GET\|HEAD` | `/produksi/{id}/bukti-selesai/{format?}` | `produksi.bukti-selesai` | `App\Http\Controllers\ProduksiController@buktiSelesai` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi view (throttle.write) |
| 376 | `PATCH` | `/produksi/{id}/cancel` | `produksi.cancel` | `App\Http\Controllers\ProduksiController@cancel` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 377 | `PATCH` | `/produksi/{id}/selesai` | `produksi.selesai` | `App\Http\Controllers\ProduksiController@selesai` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 378 | `PATCH` | `/produksi/{id}/simpan-qty` | `produksi.simpan-qty` | `App\Http\Controllers\ProduksiController@simpanQty` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 379 | `POST` | `/profil/foto` | `profil.foto.upload` | `App\Http\Controllers\UserController@uploadFoto` | `web, auth, throttle:10,1` | Semua user login (throttle:10,1) |
| 380 | `DELETE` | `/profil/foto` | `profil.foto.hapus` | `App\Http\Controllers\UserController@hapusFoto` | `web, auth, throttle:10,1` | Semua user login (throttle:10,1) |
| 381 | `GET\|HEAD` | `/purchase-order` | `purchase-order.index` | `App\Http\Controllers\PurchaseOrderController@index` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi view (throttle.write) |
| 382 | `POST` | `/purchase-order` | `purchase-order.store` | `App\Http\Controllers\PurchaseOrderController@store` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 383 | `GET\|HEAD` | `/purchase-order/create` | `purchase-order.create` | `App\Http\Controllers\PurchaseOrderController@create` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi add (throttle.write) |
| 384 | `PATCH` | `/purchase-order/{purchaseOrder}` | `purchase-order.update` | `App\Http\Controllers\PurchaseOrderController@update` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 385 | `DELETE` | `/purchase-order/{purchaseOrder}` | `purchase-order.destroy` | `App\Http\Controllers\PurchaseOrderController@destroy` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 386 | `PATCH` | `/purchase-order/{purchaseOrder}/batalkan` | `purchase-order.batalkan` | `App\Http\Controllers\PurchaseOrderController@batalkan` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 387 | `GET\|HEAD` | `/purchase-order/{purchaseOrder}/edit` | `purchase-order.edit` | `App\Http\Controllers\PurchaseOrderController@edit` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi edit (throttle.write) |
| 388 | `POST` | `/purchase-order/{purchaseOrder}/kedatangan` | `purchase-order.kedatangan` | `App\Http\Controllers\PurchaseOrderController@catatKedatangan` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 389 | `PATCH` | `/purchase-order/{purchaseOrder}/terbitkan` | `purchase-order.terbitkan` | `App\Http\Controllers\PurchaseOrderController@terbitkan` | `web, auth, menu.access, throttle.write` | Menu Pembelian Bahan [20] / Purchase Order [55] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 390 | `GET\|HEAD` | `/purchase-request` | `purchase-request.index` | `App\Http\Controllers\PurchaseRequestController@index` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi view (throttle.write) |
| 391 | `POST` | `/purchase-request` | `purchase-request.store` | `App\Http\Controllers\PurchaseRequestController@store` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi add; Operator Desain hanya lewat menu Pembelian Bahan [20], Purchase Request [54] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 392 | `GET\|HEAD` | `/purchase-request/create` | `purchase-request.create` | `App\Http\Controllers\PurchaseRequestController@create` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi add; Operator Desain hanya lewat menu Pembelian Bahan [20], Purchase Request [54] (hanya_lihat) (throttle.write) |
| 393 | `PATCH` | `/purchase-request/{purchaseRequest}` | `purchase-request.update` | `App\Http\Controllers\PurchaseRequestController@update` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi edit; Operator Desain hanya lewat menu Pembelian Bahan [20], Purchase Request [54] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 394 | `DELETE` | `/purchase-request/{purchaseRequest}` | `purchase-request.destroy` | `App\Http\Controllers\PurchaseRequestController@destroy` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi delete; Operator Desain hanya lewat menu Pembelian Bahan [20], Purchase Request [54] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 395 | `PATCH` | `/purchase-request/{purchaseRequest}/ajukan` | `purchase-request.ajukan` | `App\Http\Controllers\PurchaseRequestController@ajukan` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi edit; Operator Desain hanya lewat menu Pembelian Bahan [20], Purchase Request [54] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 396 | `GET\|HEAD` | `/purchase-request/{purchaseRequest}/edit` | `purchase-request.edit` | `App\Http\Controllers\PurchaseRequestController@edit` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Pembelian Bahan [20] / Purchase Request [54] aksi edit; Operator Desain hanya lewat menu Pembelian Bahan [20], Purchase Request [54] (hanya_lihat) (throttle.write) |
| 397 | `GET\|HEAD` | `/qc` | `qc.index` | `App\Http\Controllers\QcController@index` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] / QC & Rework [56] aksi view (throttle.write) |
| 398 | `POST` | `/qc` | `qc.store` | `App\Http\Controllers\QcController@store` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] / QC & Rework [56] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 399 | `GET\|HEAD` | `/qc/create` | `qc.create` | `App\Http\Controllers\QcController@create` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] / QC & Rework [56] aksi add; Operator Desain ditolak (hanya_lihat) (throttle.write) |
| 400 | `POST` | `/qc/rework/{id}/proses` | `qc.rework.proses` | `App\Http\Controllers\QcController@prosesRework` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] / QC & Rework [56] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 401 | `POST` | `/qc/rework/{id}/tutup` | `qc.rework.tutup` | `App\Http\Controllers\QcController@tutupRework` | `web, auth, menu.access, throttle.write` | Menu Produksi [23] / QC & Rework [56] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 402 | `GET\|HEAD` | `/quotation` | `quotation.index` | `App\Http\Controllers\QuotationController@index` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi view (throttle.write) |
| 403 | `POST` | `/quotation` | `quotation.store` | `App\Http\Controllers\QuotationController@store` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 404 | `GET\|HEAD` | `/quotation/create` | `quotation.create` | `App\Http\Controllers\QuotationController@create` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi add (throttle.write) |
| 405 | `PATCH` | `/quotation/{quotation}` | `quotation.update` | `App\Http\Controllers\QuotationController@update` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 406 | `DELETE` | `/quotation/{quotation}` | `quotation.destroy` | `App\Http\Controllers\QuotationController@destroy` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 407 | `POST` | `/quotation/{quotation}/buat-nota` | `quotation.buat-nota` | `App\Http\Controllers\QuotationController@buatNota` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 408 | `GET\|HEAD` | `/quotation/{quotation}/cetak` | `quotation.cetak` | `App\Http\Controllers\QuotationController@cetak` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi view (throttle.write) |
| 409 | `GET\|HEAD` | `/quotation/{quotation}/edit` | `quotation.edit` | `App\Http\Controllers\QuotationController@edit` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi edit (throttle.write) |
| 410 | `PATCH` | `/quotation/{quotation}/kirim` | `quotation.kirim` | `App\Http\Controllers\QuotationController@kirim` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 411 | `PATCH` | `/quotation/{quotation}/tanggapi` | `quotation.tanggapi` | `App\Http\Controllers\QuotationController@tanggapi` | `web, auth, menu.access, throttle.write` | wajib boleh_lihat_harga (jika tidak: 403); Menu Transaksi Baru [3] / Kasir Utama (Input Order) [41] / Quotation [58] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 412 | `GET\|HEAD` | `/satuan` | `satuan.index` | `App\Http\Controllers\SatuanController@index` | `web, auth, menu.access, throttle.write` | Menu Satuan [10] aksi view (throttle.write) |
| 413 | `POST` | `/satuan` | `satuan.store` | `App\Http\Controllers\SatuanController@store` | `web, auth, menu.access, throttle.write` | Menu Satuan [10] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 414 | `PUT\|PATCH` | `/satuan/{satuan}` | `satuan.update` | `App\Http\Controllers\SatuanController@update` | `web, auth, menu.access, throttle.write` | Menu Satuan [10] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 415 | `DELETE` | `/satuan/{satuan}` | `satuan.destroy` | `App\Http\Controllers\SatuanController@destroy` | `web, auth, menu.access, throttle.write` | Menu Satuan [10] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 416 | `GET\|HEAD` | `/setting-akses` | `akses.index` | `App\Http\Controllers\AksesController@index` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 417 | `POST` | `/setting-akses/update` | `akses.update` | `App\Http\Controllers\AksesController@update` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 418 | `GET\|HEAD` | `/setting-harga` | `setting-harga.index` | `App\Http\Controllers\SettingHargaController@index` | `web, auth, menu.access, throttle.write` | Menu Setting Harga [14] aksi view (throttle.write) |
| 419 | `PATCH` | `/setting-harga-tier/{id}` | `setting-harga.tier.update` | `App\Http\Controllers\SettingHargaController@updateRow` | `web, auth, menu.access, throttle.write` | Menu Setting Harga [14] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 420 | `DELETE` | `/setting-harga-tier/{id}` | `setting-harga.tier.destroy` | `App\Http\Controllers\SettingHargaController@destroyRow` | `web, auth, menu.access, throttle.write` | Menu Setting Harga [14] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 421 | `GET\|HEAD` | `/setting-harga/cetak` | `setting-harga.cetak` | `App\Http\Controllers\SettingHargaController@cetak` | `web, auth, menu.access, throttle.write` | Menu Setting Harga [14] aksi view (throttle.write) |
| 422 | `POST` | `/setting-harga/{id_produk}/copy-golongan` | `setting-harga.copy-golongan` | `App\Http\Controllers\SettingHargaController@copyKeSemuaGolongan` | `web, auth, menu.access, throttle.write` | Menu Setting Harga [14] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 423 | `POST` | `/setting-harga/{id_produk}/tier` | `setting-harga.tier.store` | `App\Http\Controllers\SettingHargaController@storeRow` | `web, auth, menu.access, throttle.write` | Menu Setting Harga [14] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 424 | `GET\|HEAD` | `/setting/landing-page-builder` | `landing-page-builder.index` | `App\Http\Controllers\LandingPageBuilderController@index` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 425 | `GET\|HEAD` | `/setting/landing-page-builder/draft` | `landing-page-builder.draft.show` | `App\Http\Controllers\LandingPageBuilderController@showDraft` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 426 | `PUT` | `/setting/landing-page-builder/draft` | `landing-page-builder.draft.save` | `App\Http\Controllers\LandingPageBuilderController@saveDraft` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 427 | `POST` | `/setting/landing-page-builder/media` | `landing-page-builder.media.upload` | `App\Http\Controllers\LandingPageBuilderController@uploadMedia` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 428 | `GET\|HEAD` | `/setting/landing-page-builder/media` | `landing-page-builder.media.list` | `App\Http\Controllers\LandingPageBuilderController@listMedia` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 429 | `DELETE` | `/setting/landing-page-builder/media/{id}` | `landing-page-builder.media.delete` | `App\Http\Controllers\LandingPageBuilderController@deleteMedia` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 430 | `GET\|HEAD` | `/setting/landing-page-builder/preview/draft` | `landing-page-builder.preview.draft` | `App\Http\Controllers\LandingPageBuilderController@previewDraft` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 431 | `GET\|HEAD` | `/setting/landing-page-builder/preview/draft/iframe` | `landing-page-builder.preview.draft.iframe` | `App\Http\Controllers\LandingPageBuilderController@previewDraftIframe` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 432 | `GET\|HEAD` | `/setting/landing-page-builder/preview/published` | `landing-page-builder.preview.published` | `App\Http\Controllers\LandingPageBuilderController@previewPublished` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 433 | `GET\|HEAD` | `/setting/landing-page-builder/preview/revision/{revisionNumber}` | `landing-page-builder.preview.revision` | `App\Http\Controllers\LandingPageBuilderController@previewRevision` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 434 | `POST` | `/setting/landing-page-builder/publish` | `landing-page-builder.publish` | `App\Http\Controllers\LandingPageBuilderController@publish` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 435 | `GET\|HEAD` | `/setting/landing-page-builder/revisions` | `landing-page-builder.revisions.list` | `App\Http\Controllers\LandingPageBuilderController@listRevisions` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 436 | `GET\|HEAD` | `/setting/landing-page-builder/revisions/{revisionNumber}` | `landing-page-builder.revisions.show` | `App\Http\Controllers\LandingPageBuilderController@showRevision` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 437 | `POST` | `/setting/landing-page-builder/revisions/{revisionNumber}/restore` | `landing-page-builder.revisions.restore` | `App\Http\Controllers\LandingPageBuilderController@restoreRevision` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 438 | `GET\|HEAD` | `/sinyal` | `sinyal` | `App\Http\Controllers\SinyalController@index` | `web, auth, throttle:polling` | Semua user login (throttle:polling) |
| 439 | `GET\|HEAD` | `/spk` | `spk.index` | `App\Http\Controllers\SpkController@index` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi view (throttle.write) |
| 440 | `GET\|HEAD` | `/spk-desain/{id}` | `spk.desain` | `App\Http\Controllers\SpkController@printDesain` | `web, auth, menu.access, throttle.write` | Menu Transaksi Baru [3] / SPK [22] / Produksi [23] / Kasir Utama (Input Order) [41] / SPK Desain (Cetak Lengkap) [64] aksi view (throttle.write) |
| 441 | `POST` | `/spk/bulk-ambil` | `spk.bulk-ambil` | `App\Http\Controllers\SpkController@bulkAmbil` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 442 | `POST` | `/spk/bulk-urgent` | `spk.bulk-urgent` | `App\Http\Controllers\SpkController@bulkUrgent` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 443 | `GET\|HEAD` | `/spk/cek-antrian-baru` | `spk.cek-antrian-baru` | `App\Http\Controllers\SpkController@cekAntrianBaru` | `web, auth, menu.access, throttle.write, throttle:polling` | Menu SPK [22] aksi view (throttle:polling, throttle.write) |
| 444 | `GET\|HEAD` | `/spk/nota/{id}/print/{format?}` | `spk.print-nota` | `App\Http\Controllers\SpkController@printNota` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi view (throttle.write) |
| 445 | `PATCH` | `/spk/{id}/ambil` | `spk.ambil` | `App\Http\Controllers\SpkController@ambilPekerjaan` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 446 | `GET\|HEAD` | `/spk/{id}/print/{format?}` | `spk.print` | `App\Http\Controllers\SpkController@print` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi view (throttle.write) |
| 447 | `PATCH` | `/spk/{id}/resolve-pending` | `spk.resolve-pending` | `App\Http\Controllers\SpkController@resolvePending` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 448 | `PATCH` | `/spk/{id}/urgent` | `spk.toggle-urgent` | `App\Http\Controllers\SpkController@toggleUrgent` | `web, auth, menu.access, throttle.write` | Menu SPK [22] aksi edit; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 449 | `GET\|HEAD` | `/stock-opname` | `stock-opname.index` | `App\Http\Controllers\StockOpnameController@index` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi view (throttle.write) |
| 450 | `POST` | `/stock-opname` | `stock-opname.store` | `App\Http\Controllers\StockOpnameController@store` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi add; Operator Desain hanya lewat menu Stock Opname [53] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 451 | `GET\|HEAD` | `/stock-opname/create` | `stock-opname.create` | `App\Http\Controllers\StockOpnameController@create` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi add; Operator Desain hanya lewat menu Stock Opname [53] (hanya_lihat) (throttle.write) |
| 452 | `PATCH` | `/stock-opname/{stockOpname}` | `stock-opname.update-details` | `App\Http\Controllers\StockOpnameController@updateDetails` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi edit; Operator Desain hanya lewat menu Stock Opname [53] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 453 | `DELETE` | `/stock-opname/{stockOpname}` | `stock-opname.destroy` | `App\Http\Controllers\StockOpnameController@destroy` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi delete; Operator Desain hanya lewat menu Stock Opname [53] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 454 | `PATCH` | `/stock-opname/{stockOpname}/ajukan` | `stock-opname.ajukan` | `App\Http\Controllers\StockOpnameController@ajukan` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi edit; Operator Desain hanya lewat menu Stock Opname [53] (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 455 | `GET\|HEAD` | `/stock-opname/{stockOpname}/edit` | `stock-opname.edit` | `App\Http\Controllers\StockOpnameController@edit` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Stock Opname [53] aksi edit; Operator Desain hanya lewat menu Stock Opname [53] (hanya_lihat) (throttle.write) |
| 456 | `GET\|HEAD` | `/storage/{folder}/{path}` | `berkas.privat` | `App\Http\Controllers\BerkasPrivatController@tampil` | `web, auth` | Semua user login |
| 457 | `GET\|HEAD` | `/storage/{path}` | `storage.local` | `Closure` | `` | Publik (tanpa auth) |
| 458 | `PUT` | `/storage/{path}` | `storage.local.upload` | `Closure` | `` | Publik (tanpa auth) |
| 459 | `GET\|HEAD` | `/supplier` | `supplier.index` | `App\Http\Controllers\SupplierController@index` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] aksi view (throttle.write) |
| 460 | `POST` | `/supplier` | `supplier.store` | `App\Http\Controllers\SupplierController@store` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 461 | `POST` | `/supplier/store-ajax` | `supplier.store-ajax` | `App\Http\Controllers\SupplierController@storeAjax` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] / Kedatangan Bahan [17] / Pembelian Bahan [20] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 462 | `PUT\|PATCH` | `/supplier/{supplier}` | `supplier.update` | `App\Http\Controllers\SupplierController@update` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 463 | `DELETE` | `/supplier/{supplier}` | `supplier.destroy` | `App\Http\Controllers\SupplierController@destroy` | `web, auth, menu.access, throttle.write` | Menu Supplier [9] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 464 | `GET\|HEAD` | `/sw.js` | `pwa.sw` | `App\Http\Controllers\PwaController@serviceWorker` | `web` | Publik (tanpa auth) |
| 465 | `GET\|HEAD` | `/up` | `-` | `Closure` | `` | Publik (tanpa auth) |
| 466 | `GET\|HEAD` | `/users` | `-` | `App\Http\Controllers\UserController@index` | `web, auth, menu.access, throttle.write` | Menu Data User [6] aksi view (throttle.write) |
| 467 | `POST` | `/users/aktifkan/{id}` | `users.aktifkan` | `App\Http\Controllers\UserController@aktifkan` | `web, auth, menu.access, throttle.write` | Menu Data User [6] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 468 | `DELETE` | `/users/delete/{id}` | `-` | `App\Http\Controllers\UserController@destroy` | `web, auth, menu.access, throttle.write` | Menu Data User [6] aksi delete; Owner (roles_baca_saja) ditolak (throttle.write) |
| 469 | `POST` | `/users/nonaktifkan/{id}` | `users.nonaktifkan` | `App\Http\Controllers\UserController@nonaktifkan` | `web, auth, menu.access, throttle.write` | Menu Data User [6] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 470 | `POST` | `/users/store` | `users.store` | `App\Http\Controllers\UserController@store` | `web, auth, menu.access, throttle.write` | Menu Data User [6] aksi add; Owner (roles_baca_saja) ditolak (throttle.write) |
| 471 | `PUT` | `/users/update/{id}` | `-` | `App\Http\Controllers\UserController@update` | `web, auth, menu.access, throttle.write` | Menu Data User [6] aksi edit; Owner (roles_baca_saja) ditolak (throttle.write) |
| 472 | `GET\|HEAD` | `/users/{id}/akses` | `akses.user` | `App\Http\Controllers\AksesController@userIndex` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 473 | `POST` | `/users/{id}/akses` | `akses.user.update` | `App\Http\Controllers\AksesController@userUpdate` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 474 | `POST` | `/users/{id}/akses/reset` | `akses.user.reset` | `App\Http\Controllers\AksesController@userReset` | `web, auth, menu.access, throttle.write, hanya.admin` | Administrator saja (middleware hanya.admin) (throttle.write) |
| 475 | `GET\|HEAD` | `/waste` | `waste.index` | `App\Http\Controllers\WasteController@index` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Produksi [23] / Waste Management [57] aksi view (throttle.write) |
| 476 | `POST` | `/waste` | `waste.store` | `App\Http\Controllers\WasteController@store` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Produksi [23] / Waste Management [57] aksi add; Operator Desain ditolak (hanya_lihat); Owner (roles_baca_saja) ditolak (throttle.write) |
| 477 | `GET\|HEAD` | `/waste/create` | `waste.create` | `App\Http\Controllers\WasteController@create` | `web, auth, menu.access, throttle.write` | Menu Master Bahan [1] / Produksi [23] / Waste Management [57] aksi add; Operator Desain ditolak (hanya_lihat) (throttle.write) |

## 5. Inventaris Blade, component, partial, modal, dan endpoint

Semua 217 file `.blade.php` dipindai statis untuk panggilan `route()`, `url()`, `fetch()`, `axios.*()`, atribut `data-url`/`action`, serta blok `<x-modal>`. Kolom endpoint berisi endpoint yang terdeteksi dari source; endpoint yang dibentuk dinamis lewat JavaScript (concatenation/variabel) ditandai dengan nilai template aslinya.

### 5.1 Rekapitulasi per direktori

| Direktori | File Blade | Modal `<x-modal>` terdeteksi |
|---|---:|---:|
| `resources/views/(root)` | 7 | 0 |
| `resources/views/accounting-period` | 1 | 1 |
| `resources/views/akses` | 3 | 0 |
| `resources/views/akuntansi` | 7 | 0 |
| `resources/views/analisis` | 6 | 1 |
| `resources/views/approval` | 1 | 1 |
| `resources/views/audit-log` | 1 | 0 |
| `resources/views/audit-owner` | 1 | 0 |
| `resources/views/backup` | 1 | 0 |
| `resources/views/berkas-order` | 1 | 0 |
| `resources/views/collecting` | 1 | 0 |
| `resources/views/components` | 16 | 0 |
| `resources/views/errors` | 8 | 0 |
| `resources/views/finishing` | 1 | 3 |
| `resources/views/jasa-jahit` | 1 | 6 |
| `resources/views/jersey` | 21 | 6 |
| `resources/views/kartu_stok` | 2 | 1 |
| `resources/views/kas-kecil` | 1 | 0 |
| `resources/views/kasir` | 7 | 4 |
| `resources/views/kedatangan-bahan` | 2 | 1 |
| `resources/views/konsumen` | 1 | 0 |
| `resources/views/konsumen-deposit` | 1 | 2 |
| `resources/views/laporan` | 18 | 0 |
| `resources/views/layouts` | 4 | 0 |
| `resources/views/log-aplikasi` | 1 | 0 |
| `resources/views/master` | 24 | 34 |
| `resources/views/monitoring_cetak` | 2 | 0 |
| `resources/views/partials` | 18 | 2 |
| `resources/views/pembelian-bahan` | 5 | 1 |
| `resources/views/pengaturan` | 15 | 0 |
| `resources/views/penjualan` | 4 | 2 |
| `resources/views/penjualan-barang` | 1 | 1 |
| `resources/views/postingan` | 4 | 0 |
| `resources/views/produksi` | 2 | 2 |
| `resources/views/publik` | 8 | 0 |
| `resources/views/purchase-order` | 2 | 0 |
| `resources/views/purchase-request` | 2 | 0 |
| `resources/views/qc` | 2 | 0 |
| `resources/views/quotation` | 3 | 0 |
| `resources/views/spk` | 6 | 0 |
| `resources/views/stock-opname` | 3 | 0 |
| `resources/views/waste` | 2 | 0 |

### 5.2 Daftar lengkap file Blade + endpoint yang dipanggil

| # | File Blade (relatif `resources/views`) | Endpoint terdeteksi | Form | `{!! !!}` | Modal terdeteksi |
|---:|---|---|---:|---:|---|
| 1 | `accounting-period/index.blade.php` | `PATCH /accounting-period/buka [accounting-period.buka]`<br>`PATCH /accounting-period/tutup [accounting-period.tutup]` | 2 | 0 | x-modal#tutup-periode ("Tutup Periode Akuntansi") → PATCH /accounting-period/tutup [accounting-period.tutup] |
| 2 | `akses/_matriks.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 3 | `akses/index.blade.php` | `GET\|HEAD /setting-akses [akses.index]`<br>`POST /setting-akses/update [akses.update]` | 1 | 0 | — |
| 4 | `akses/user.blade.php` | `POST /users/{id}/akses [akses.user.update]`<br>`POST /users/{id}/akses/reset [akses.user.reset]`<br>`url: /users` | 2 | 0 | — |
| 5 | `akuntansi/_subnav.blade.php` | `GET\|HEAD /akun [akun.index]` | 0 | 0 | — |
| 6 | `akuntansi/buku-besar.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 7 | `akuntansi/jurnal.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 8 | `akuntansi/laba-rugi.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 9 | `akuntansi/neraca-saldo.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 10 | `akuntansi/neraca.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 11 | `akuntansi/perbandingan.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 12 | `analisis/analisis.blade.php` | `GET\|HEAD /analisis/csv [laporan.analisis-csv]`<br>`GET\|HEAD /analisis [laporan.analisis]`<br>`GET\|HEAD /laporan/piutang [laporan.piutang]`<br>`GET\|HEAD /backup [backup.index]` | 0 | 0 | — |
| 13 | `analisis/biaya-tinta.blade.php` | `DELETE /laporan/biaya-tinta/pengaturan/{id} [laporan.biaya-tinta.hapus]`<br>`POST /laporan/biaya-tinta/pengaturan [laporan.biaya-tinta.simpan]` | 3 | 0 | x-modal#pengaturan-tinta ("Pengaturan Pemakaian Tinta") → POST /laporan/biaya-tinta/pengaturan [laporan.biaya-tinta.simpan] |
| 14 | `analisis/dashboard.blade.php` | `GET\|HEAD /eksekutif [eksekutif.dashboard]`<br>`GET\|HEAD /laporan/order [laporan.order]`<br>`GET\|HEAD /laporan/profitabilitas [laporan.profitabilitas]`<br>`GET\|HEAD /laporan/pemakaian-bahan [laporan.pemakaian-bahan]`<br>`GET\|HEAD /laporan/job-costing [laporan.job-costing]` | 1 | 0 | — |
| 15 | `analisis/partials/delta-badge.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 16 | `analisis/pemakaian-bahan.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 17 | `analisis/profitabilitas.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 18 | `approval/index.blade.php` | `url: /approval` | 2 | 0 | x-modal#tolak-approval ("Tolak Pengajuan") |
| 19 | `audit-log/index.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 20 | `audit-owner/index.blade.php` | `GET\|HEAD /audit-owner/csv [audit-owner.csv]` | 1 | 0 | — |
| 21 | `backup/index.blade.php` | `POST /backup/jalankan [backup.jalankan]` | 1 | 0 | — |
| 22 | `berkas-order/show.blade.php` | `GET\|HEAD /penjualan/{id} [penjualan.show]`<br>`POST /berkas-order/{idTransaksi}/unggah [berkas-order.unggah]` | 1 | 0 | — |
| 23 | `collecting/index.blade.php` | `GET\|HEAD /collecting/cek-antrian-baru [collecting.cek-antrian-baru]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`GET\|HEAD /collecting [collecting.index]`<br>`url: /collecting` | 1 | 0 | — |
| 24 | `components/badge.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 25 | `components/button.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 26 | `components/card.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 27 | `components/empty-state.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 28 | `components/form/group.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 1 | — |
| 29 | `components/form/input.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 30 | `components/form/select.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 31 | `components/hint.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 32 | `components/laporan/print-table.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 33 | `components/laporan/resume-table.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 34 | `components/modal.blade.php` | — (tidak ada endpoint langsung dari source) | 4 | 2 | dialog/manual: `modal-{{ $id }}`, `modal-{{ $id }}-title` |
| 35 | `components/page-header.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 36 | `components/polling-notifikasi.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 37 | `components/table.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 38 | `components/table/pagination.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 39 | `components/thumb-berkas.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 40 | `dashboard-desain.blade.php` | `GET\|HEAD /dashboard [dashboard]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /spk [spk.index]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`GET\|HEAD /collecting [collecting.index]` | 0 | 0 | — |
| 41 | `dashboard-gudang.blade.php` | `GET\|HEAD /dashboard [dashboard]`<br>`GET\|HEAD /bahan-baku [bahan.index]`<br>`GET\|HEAD /laporan/stok-bahan [laporan.stok-bahan]`<br>`GET\|HEAD /kedatangan-bahan [kedatangan-bahan.index]` | 0 | 0 | — |
| 42 | `dashboard-produksi.blade.php` | `GET\|HEAD /dashboard [dashboard]`<br>`GET\|HEAD /spk [spk.index]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`GET\|HEAD /finishing [finishing.index]` | 0 | 0 | — |
| 43 | `dashboard.blade.php` | `GET\|HEAD /dashboard [dashboard]`<br>`GET\|HEAD /dashboard/api/kpi [dashboard.kpi-api]` | 0 | 0 | — |
| 44 | `errors/403.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 45 | `errors/404.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 46 | `errors/405.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 47 | `errors/419.blade.php` | `url: /masuk` | 0 | 0 | — |
| 48 | `errors/429.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 49 | `errors/500.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 50 | `errors/503.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 51 | `errors/master.blade.php` | `url: /` | 0 | 2 | — |
| 52 | `finishing/index.blade.php` | `GET\|HEAD /finishing [finishing.index]`<br>`DELETE /finishing/{finishing} [finishing.destroy]`<br>`PATCH /finishing-harga/{id} [finishing.harga.update]`<br>`POST /finishing/{id}/harga [finishing.harga.store]`<br>`POST /finishing [finishing.store]`<br>`url: finishing`<br>`url: /finishing-harga` | 7 | 0 | x-modal#? ("?") → PATCH /finishing-harga/{id} [finishing.harga.update], POST /finishing/{id}/harga [finishing.harga.store]; x-modal#tambah-finishing ("Finishing Baru") → POST /finishing [finishing.store]; x-modal#edit-finishing ("Perbarui Finishing") |
| 53 | `jasa-jahit/index.blade.php` | `DELETE /jasa-jahit/penjahit/{id} [jasa-jahit.penjahit.destroy]`<br>`DELETE /jasa-jahit/{id} [jasa-jahit.destroy]`<br>`GET\|HEAD /jersey/{order} [jersey.orders.show]`<br>`DELETE /jasa-jahit/catat/{id} [jasa-jahit.catat.destroy]`<br>`POST /jasa-jahit/penjahit [jasa-jahit.penjahit.store]`<br>`POST /jasa-jahit [jasa-jahit.store]`<br>`POST /jasa-jahit/bayar [jasa-jahit.bayar]`<br>`POST /jasa-jahit/catat-jersey [jasa-jahit.catat-jersey.store]`<br>`POST /jasa-jahit/catat [jasa-jahit.catat.store]`<br>`url: /jasa-jahit`<br>`url: /jasa-jahit/penjahit`<br>`url: /jasa-jahit/jersey` | 9 | 0 | x-modal#penjahit-buat ("Penjahit Baru") → POST /jasa-jahit/penjahit [jasa-jahit.penjahit.store]; x-modal#penjahit-ubah ("Ubah Penjahit"); x-modal#jahit-{{ $mode }} ("$judul"); x-modal#bayar-penjahit ("Bayar Penjahit") → POST /jasa-jahit/bayar [jasa-jahit.bayar]; x-modal#jahit-jersey ("Catat Jahit Jersey") → POST /jasa-jahit/catat-jersey [jasa-jahit.catat-jersey.store]; x-modal#jahit-catat ("Catat Jahit Nota") → POST /jasa-jahit/catat [jasa-jahit.catat.store] |
| 54 | `jersey/keuangan/index.blade.php` | `GET\|HEAD /jersey [jersey.orders.index]`<br>`GET\|HEAD /jersey/{order} [jersey.orders.show]` | 1 | 0 | — |
| 55 | `jersey/master/_filter-toolbar.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 56 | `jersey/master/_row-harga.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 57 | `jersey/master/_row-simple.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 58 | `jersey/master/_row-size.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 59 | `jersey/master/index.blade.php` | `GET\|HEAD /jersey [jersey.orders.index]`<br>`url: /jersey/master/product-types`<br>`url: /jersey/master/categories`<br>`url: /jersey/master/materials`<br>`url: /jersey/master/sleeve-types`<br>`url: /jersey/master/collar-types`<br>`url: /jersey/master/sizes`<br>`url: /jersey/master/components`<br>`url: /jersey/master/usage`<br>`url: /jersey/master/sleeve-usage`<br>`url: /jersey/master/collar-usage`<br>`url: /jersey/master/price-settings/bulk`<br>`url: /jersey/master/price-settings`<br>`url: /jersey/master/entity` | 12 | 0 | x-modal#edit-simple ("Ubah Data"); x-modal#edit-komponen-scope ("Cakupan Komponen"); x-modal#edit-ukuran ("Ubah Ukuran"); x-modal#edit-harga ("Ubah Tier Harga") |
| 60 | `jersey/orders/_csv-pemain-card-buttons.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 61 | `jersey/orders/_csv-pemain-hasil-panel.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 62 | `jersey/orders/_csv-pemain-tools.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 63 | `jersey/orders/_line-card-fields.blade.php` | `GET\|HEAD /jersey/master [jersey.master.index]` | 0 | 0 | — |
| 64 | `jersey/orders/_player-row-fields.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 65 | `jersey/orders/_size-helper.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 66 | `jersey/orders/_spk-sheet.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 67 | `jersey/orders/_urut-ekspor-pemain.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 68 | `jersey/orders/create.blade.php` | `POST /jersey/store [jersey.orders.store]`<br>`GET\|HEAD /konsumen [konsumen.index]`<br>`POST /jersey/upload-thumbnail [jersey.orders.upload-thumbnail]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]`<br>`POST /jersey/preview-harga [jersey.orders.preview-harga]`<br>`POST /jersey/cek-kelengkapan [jersey.orders.cek-kelengkapan]` | 1 | 0 | — |
| 69 | `jersey/orders/edit-lines.blade.php` | `GET\|HEAD /jersey/{order} [jersey.orders.show]`<br>`PUT /jersey/{order}/lines [jersey.orders.update-lines]`<br>`POST /jersey/upload-thumbnail [jersey.orders.upload-thumbnail]`<br>`POST /jersey/preview-harga [jersey.orders.preview-harga]`<br>`POST /jersey/cek-kelengkapan [jersey.orders.cek-kelengkapan]` | 1 | 0 | — |
| 70 | `jersey/orders/index.blade.php` | `GET\|HEAD /jersey/master [jersey.master.index]`<br>`GET\|HEAD /jersey/create [jersey.orders.create]`<br>`GET\|HEAD /jersey [jersey.orders.index]`<br>`GET\|HEAD /jersey/{order} [jersey.orders.show]`<br>`GET\|HEAD /jersey/{order}/print/{format?} [jersey.orders.print]` | 1 | 0 | — |
| 71 | `jersey/orders/print.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 72 | `jersey/orders/show.blade.php` | `GET\|HEAD /jersey/{order}/print/{format?} [jersey.orders.print]`<br>`GET\|HEAD /jersey/{order}/spk [jersey.orders.spk-semua]`<br>`GET\|HEAD /jersey/{order}/edit-lines [jersey.orders.edit-lines]`<br>`GET\|HEAD /jersey [jersey.orders.index]`<br>`DELETE /jersey/{order} [jersey.orders.destroy]`<br>`GET\|HEAD /jersey/{order}/lines/{line}/spk [jersey.orders.lines.spk]`<br>`DELETE /jersey/keuangan/bayar/{payment} [jersey.keuangan.bayar.destroy]`<br>`PUT /jersey/{order} [jersey.orders.update]`<br>`PUT /jersey/{order}/sublime-usage/{usage} [jersey.orders.sublime-usage.update]`<br>`POST /jersey/{order}/sublime-usage [jersey.orders.sublime-usage]`<br>`POST /jersey/{order}/lines/susulan [jersey.orders.lines.susulan]`<br>`POST /jersey/keuangan/{order}/bayar [jersey.keuangan.bayar.store]`<br>`POST /jersey/keuangan/upload-bukti [jersey.keuangan.upload-bukti]`<br>`POST /jersey/preview-harga [jersey.orders.preview-harga]`<br>`POST /jersey/upload-thumbnail [jersey.orders.upload-thumbnail]`<br>`POST /jersey/cek-kelengkapan [jersey.orders.cek-kelengkapan]` | 7 | 0 | x-modal#tambah-susulan ("Tambah Barang Susulan") → POST /jersey/{order}/lines/susulan [jersey.orders.lines.susulan]; x-modal#tambah-pembayaran ("Catat Pembayaran") → POST /jersey/keuangan/{order}/bayar [jersey.keuangan.bayar.store] |
| 73 | `jersey/orders/spk-print-semua.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 74 | `jersey/orders/spk-print.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 75 | `kartu_stok/detail.blade.php` | `url: /kartu-stok`<br>`url: /kartu-stok/` | 1 | 0 | — |
| 76 | `kartu_stok/index.blade.php` | `GET\|HEAD /kartu-stok [kartu-stok.index]`<br>`POST /kartu-stok/adjustment [kartu-stok.adjustment]`<br>`url: /kartu-stok/` | 2 | 0 | x-modal#penyesuaian-stok ("Penyesuaian Stok") → POST /kartu-stok/adjustment [kartu-stok.adjustment] |
| 77 | `kas-kecil/index.blade.php` | `POST /kas-kecil/saldo-awal [kas-kecil.saldo-awal]`<br>`POST /kas-kecil [kas-kecil.store]`<br>`GET\|HEAD /kategori-kas-kecil [kategori-kas-kecil.index]`<br>`GET\|HEAD /kas-kecil [kas-kecil.index]`<br>`DELETE /kas-kecil/{kasKecil} [kas-kecil.destroy]` | 4 | 0 | — |
| 78 | `kasir/form_pembayaran.blade.php` | `GET\|HEAD /kasir/monitoring [kasir.index]`<br>`GET\|HEAD /kasir/kelola-kas [kasir.kelola]`<br>`url: /kasir/proses-bayar` | 1 | 1 | x-modal#custom-harga ("Custom Harga"); dialog/manual: `modal-preview-berkas-form`, `modal-preview-berkas-form-img` |
| 79 | `kasir/kelola_kas.blade.php` | `GET\|HEAD /kasir/closing-preview [kasir.preview-closing]`<br>`POST /kasir/kas-manual [kasir.kas-manual.store]`<br>`GET\|HEAD /laporan/kas/gerbang [laporan.kas.gerbang]`<br>`GET\|HEAD /kasir/kelola-kas [kasir.kelola]`<br>`GET\|HEAD /kasir/print-opsi/{id} [kasir.print-opsi]`<br>`POST /kasir/bayar/{idPembayaran}/koreksi-metode [kasir.bayar.koreksi-metode]`<br>`POST /kasir/store-kas [kasir.store-kas]` | 4 | 2 | x-modal#kas-manual ("Alur Kas Kasir") → POST /kasir/kas-manual [kasir.kas-manual.store]; x-modal#koreksi-metode ("Koreksi Metode Pembayaran") → POST /kasir/bayar/{idPembayaran}/koreksi-metode [kasir.bayar.koreksi-metode] |
| 80 | `kasir/monitoring_transaksi.blade.php` | `GET\|HEAD /kasir/kelola-kas [kasir.kelola]`<br>`GET\|HEAD /kasir/monitoring [kasir.index]`<br>`POST /kasir/terima/{id} [kasir.terimaTransaksi]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]`<br>`url: /kasir/waiting-list`<br>`url: /kasir/bayar-form/`<br>`url: /kasir/print-opsi/`<br>`url: /kasir/history`<br>`url: /kasir/check-pembayaran`<br>`url: /kasir/bayar-form` | 2 | 0 | x-modal#scan-barcode ("Scan Barcode SPK / Nota") |
| 81 | `kasir/preview_closing.blade.php` | `GET\|HEAD /kasir/kelola-kas [kasir.kelola]`<br>`GET\|HEAD /kasir/waiting-list [kasir.waiting]`<br>`POST /kasir/closing-simpan [kasir.simpan-closing]` | 1 | 0 | dialog/manual: `input-sisa-modal` |
| 82 | `kasir/print_closing.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 83 | `kasir/print_nota.blade.php` | `GET\|HEAD /kasir/kelola-kas [kasir.kelola]` | 0 | 1 | — |
| 84 | `kasir/waiting_list.blade.php` | `GET\|HEAD /kasir/monitoring [kasir.index]`<br>`GET\|HEAD /kasir/kelola-kas [kasir.kelola]`<br>`POST /kasir/terima/{id} [kasir.terimaTransaksi]` | 2 | 0 | — |
| 85 | `kedatangan-bahan/create.blade.php` | `PUT\|PATCH /kedatangan-bahan/{kedatangan_bahan} [kedatangan-bahan.update]`<br>`POST /kedatangan-bahan [kedatangan-bahan.store]`<br>`GET\|HEAD /ajax/bahan [ajax.bahan]` | 1 | 0 | x-modal#bahan-search ("Cari Bahan Baku") |
| 86 | `kedatangan-bahan/index.blade.php` | `GET\|HEAD /kedatangan-bahan/create [kedatangan-bahan.create]`<br>`GET\|HEAD /kedatangan-bahan [kedatangan-bahan.index]`<br>`POST /kedatangan-bahan/bulk/delete [kedatangan-bahan.bulk-delete]`<br>`GET\|HEAD /kedatangan-bahan/{kedatangan_bahan}/edit [kedatangan-bahan.edit]`<br>`url: kedatangan-bahan/validate`<br>`url: kedatangan-bahan` | 2 | 0 | — |
| 87 | `konsumen-deposit/index.blade.php` | `POST /konsumen-deposit [konsumen-deposit.store]`<br>`POST /konsumen-deposit/kembalikan [konsumen-deposit.kembalikan]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]` | 2 | 0 | x-modal#? ("?") → POST /konsumen-deposit [konsumen-deposit.store]; x-modal#deposit-kembali ("Kembalikan Uang Deposit") → POST /konsumen-deposit/kembalikan [konsumen-deposit.kembalikan] |
| 88 | `konsumen/timeline.blade.php` | `GET\|HEAD /konsumen [konsumen.index]` | 0 | 0 | — |
| 89 | `landing-page-public.blade.php` | `GET\|HEAD /masuk [login]`<br>`url: /` | 1 | 4 | — |
| 90 | `laporan/belanja-bahan.blade.php` | `GET\|HEAD /laporan/belanja-bahan [laporan.belanja-bahan]` | 1 | 0 | — |
| 91 | `laporan/biaya-desain.blade.php` | `GET\|HEAD /laporan/biaya-desain [laporan.biaya-desain]`<br>`POST /laporan/biaya-desain/bayar [laporan.biaya-desain.bayar]` | 2 | 0 | — |
| 92 | `laporan/evaluasi-master.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 93 | `laporan/hpp.blade.php` | `GET\|HEAD /laporan/hpp [laporan.hpp]` | 1 | 0 | — |
| 94 | `laporan/hutang.blade.php` | `GET\|HEAD /pembelian-bahan/{pembelian_bahan} [pembelian-bahan.show]` | 0 | 0 | — |
| 95 | `laporan/job-costing.blade.php` | — (tidak ada endpoint langsung dari source) | 1 | 0 | — |
| 96 | `laporan/kas.blade.php` | `GET\|HEAD /laporan/kas [laporan.kas]`<br>`GET\|HEAD /kasir/print-closing/{id}/{format} [kasir.print-closing]` | 1 | 0 | — |
| 97 | `laporan/kas_gerbang.blade.php` | `GET\|HEAD /laporan/kas/gerbang [laporan.kas.gerbang]`<br>`GET\|HEAD /kasir/kelola-kas [kasir.kelola]` | 1 | 0 | — |
| 98 | `laporan/kebocoran-tagihan.blade.php` | `GET\|HEAD /laporan/kebocoran-tagihan [laporan.kebocoran-tagihan]`<br>`GET\|HEAD /berkas-order/{idTransaksi} [berkas-order.show]` | 1 | 0 | — |
| 99 | `laporan/order-jersey.blade.php` | `GET\|HEAD /laporan/order-jersey [laporan.order-jersey]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]` | 1 | 0 | — |
| 100 | `laporan/order.blade.php` | `GET\|HEAD /laporan/order [laporan.order]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]` | 1 | 0 | — |
| 101 | `laporan/pemasukan-pengeluaran.blade.php` | `GET\|HEAD /laporan/pemasukan [laporan.pemasukan]`<br>`GET\|HEAD /laporan/pengeluaran [laporan.pengeluaran]`<br>`GET\|HEAD /laporan/pemasukan-pengeluaran [laporan.pemasukan-pengeluaran]` | 1 | 0 | — |
| 102 | `laporan/pemasukan.blade.php` | `GET\|HEAD /laporan/pemasukan [laporan.pemasukan]` | 1 | 0 | — |
| 103 | `laporan/pengeluaran.blade.php` | `GET\|HEAD /laporan/pengeluaran [laporan.pengeluaran]` | 1 | 0 | — |
| 104 | `laporan/piutang.blade.php` | `GET\|HEAD /laporan/piutang [laporan.piutang]`<br>`POST /laporan/piutang/wa-template [laporan.piutang.wa-template]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]` | 2 | 0 | — |
| 105 | `laporan/produksi.blade.php` | `GET\|HEAD /laporan/produksi [laporan.produksi]` | 1 | 4 | — |
| 106 | `laporan/restock.blade.php` | `GET\|HEAD /purchase-request/create [purchase-request.create]` | 0 | 0 | — |
| 107 | `laporan/stok-bahan.blade.php` | `GET\|HEAD /laporan/stok-bahan [laporan.stok-bahan]` | 1 | 0 | — |
| 108 | `layouts/_app-footer.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 109 | `layouts/_chat-sticky.blade.php` | `GET\|HEAD /chat/pesan [chat.pesan]`<br>`POST /chat/kirim [chat.kirim]`<br>`PATCH /chat/pesan/{id} [chat.update]`<br>`DELETE /chat/pesan/{id} [chat.hapus]`<br>`POST /chat/baca [chat.baca]`<br>`GET\|HEAD /chat/tujuan [chat.tujuan]`<br>`GET\|HEAD /catatan [catatan.index]`<br>`POST /catatan [catatan.store]`<br>`GET\|HEAD /catatan/konsumen [catatan.konsumen]`<br>`GET\|HEAD /catatan/pesanan [catatan.pesanan]` | 2 | 0 | — |
| 110 | `layouts/_premium-bar.blade.php` | `GET\|HEAD /eksekutif [eksekutif.dashboard]`<br>`GET\|HEAD /audit-owner [audit-owner.index]`<br>`GET\|HEAD /laporan/kebocoran-tagihan [laporan.kebocoran-tagihan]`<br>`GET\|HEAD /log-aktivitas [audit-log.index]`<br>`GET\|HEAD /penjualan/kasir [penjualan.create]`<br>`GET\|HEAD /penjualan-barang [penjualan-barang.create]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /spk [spk.index]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`GET\|HEAD /collecting [collecting.index]`<br>`GET\|HEAD /pembelian-bahan [pembelian-bahan.index]`<br>`GET\|HEAD /stock-opname [stock-opname.index]`<br>`GET\|HEAD /gudang [gudang.index]`<br>`GET\|HEAD /kategori [kategori.index]`<br>`GET\|HEAD /jenis-bahan [jenis-bahan.index]`<br>`GET\|HEAD /konsumen-deposit [konsumen-deposit.index]`<br>`GET\|HEAD /jasa [jasa.index]`<br>`GET\|HEAD /jasa-jahit [jasa-jahit.index]`<br>`GET\|HEAD /platform-belanja [platform-belanja.index]`<br>`GET\|HEAD /kas-kecil [kas-kecil.index]`<br>`GET\|HEAD /kategori-kas-kecil [kategori-kas-kecil.index]`<br>`GET\|HEAD /laporan/order [laporan.order]`<br>`GET\|HEAD /laporan/produksi [laporan.produksi]`<br>`GET\|HEAD /laporan/kas [laporan.kas]`<br>`GET\|HEAD /laporan/pemasukan-pengeluaran [laporan.pemasukan-pengeluaran]`<br>`GET\|HEAD /laporan/belanja-bahan [laporan.belanja-bahan]`<br>`GET\|HEAD /laporan/hutang [laporan.hutang]`<br>`GET\|HEAD /laporan/order-jersey [laporan.order-jersey]`<br>`GET\|HEAD /laporan/piutang [laporan.piutang]`<br>`GET\|HEAD /laporan/stok-bahan [laporan.stok-bahan]`<br>`GET\|HEAD /laporan/pemakaian-bahan [laporan.pemakaian-bahan]`<br>`GET\|HEAD /laporan/evaluasi-master [laporan.evaluasi-master]`<br>`GET\|HEAD /laporan/biaya-tinta [laporan.biaya-tinta]`<br>`GET\|HEAD /laporan/hpp [laporan.hpp]`<br>`GET\|HEAD /laporan/profitabilitas [laporan.profitabilitas]`<br>`GET\|HEAD /laporan/job-costing [laporan.job-costing]`<br>`GET\|HEAD /laporan/biaya-desain [laporan.biaya-desain]`<br>`GET\|HEAD /akun [akun.index]`<br>`GET\|HEAD /akuntansi/jurnal [akuntansi.jurnal]`<br>`GET\|HEAD /accounting-period [accounting-period.index]`<br>`GET\|HEAD /jersey/create [jersey.orders.create]`<br>`GET\|HEAD /pengaturan-jam-kerja [jam-kerja.index]`<br>`GET\|HEAD /pengaturan-desainer [desainer.pengaturan]`<br>`GET\|HEAD /approval [approval.index]`<br>`GET\|HEAD /backup [backup.index]`<br>`url: /dashboard`<br>`url: /quotation`<br>`url: /kasir/monitoring`<br>`url: /qc`<br>`url: /waste`<br>`url: /purchase-request`<br>`url: /purchase-order`<br>`url: /kedatangan-bahan`<br>`url: /bahan-baku`<br>`url: /merk`<br>`url: /satuan`<br>`url: /mesin`<br>`url: /konsumen`<br>`url: /golongan`<br>`url: /produk`<br>`url: /finishing`<br>`url: /setting-harga`<br>`url: /harga-promo`<br>`url: /supplier`<br>`url: /bank`<br>`url: /karyawan`<br>`url: /jersey`<br>`url: /jersey/master`<br>`url: /jersey/keuangan`<br>`url: /users`<br>`url: /pengaturan-aplikasi` | 0 | 0 | — |
| 111 | `layouts/app.blade.php` | `GET\|HEAD /manifest.webmanifest [pwa.manifest]`<br>`GET\|HEAD /sw.js [pwa.sw]`<br>`GET\|HEAD /postingan [postingan.index]`<br>`GET\|HEAD /eksekutif [eksekutif.dashboard]`<br>`GET\|HEAD /audit-owner [audit-owner.index]`<br>`GET\|HEAD /stock-opname [stock-opname.index]`<br>`GET\|HEAD /pembelian-bahan [pembelian-bahan.index]`<br>`GET\|HEAD /spk [spk.index]`<br>`GET\|HEAD /monitoring-cetak [monitoring-cetak.index]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`GET\|HEAD /collecting [collecting.index]`<br>`GET\|HEAD /kategori [kategori.index]`<br>`GET\|HEAD /jenis-bahan [jenis-bahan.index]`<br>`GET\|HEAD /merk [merk.index]`<br>`GET\|HEAD /gudang [gudang.index]`<br>`GET\|HEAD /konsumen-deposit [konsumen-deposit.index]`<br>`GET\|HEAD /golongan [golongan.index]`<br>`GET\|HEAD /jasa [jasa.index]`<br>`GET\|HEAD /jasa-jahit [jasa-jahit.index]`<br>`GET\|HEAD /harga-siap-cetak [harga-siap-cetak.index]`<br>`GET\|HEAD /platform-belanja [platform-belanja.index]`<br>`GET\|HEAD /penjualan/kasir [penjualan.create]`<br>`GET\|HEAD /penjualan-barang [penjualan-barang.create]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /kas-kecil [kas-kecil.index]`<br>`GET\|HEAD /kategori-kas-kecil [kategori-kas-kecil.index]`<br>`GET\|HEAD /laporan/order [laporan.order]`<br>`GET\|HEAD /laporan/kebocoran-tagihan [laporan.kebocoran-tagihan]`<br>`GET\|HEAD /laporan/produksi [laporan.produksi]`<br>`GET\|HEAD /laporan/kas [laporan.kas]`<br>`GET\|HEAD /laporan/pemasukan-pengeluaran [laporan.pemasukan-pengeluaran]`<br>`GET\|HEAD /laporan/belanja-bahan [laporan.belanja-bahan]`<br>`GET\|HEAD /laporan/hutang [laporan.hutang]`<br>`GET\|HEAD /laporan/order-jersey [laporan.order-jersey]`<br>`GET\|HEAD /laporan/piutang [laporan.piutang]`<br>`GET\|HEAD /laporan/stok-bahan [laporan.stok-bahan]`<br>`GET\|HEAD /laporan/pemakaian-bahan [laporan.pemakaian-bahan]`<br>`GET\|HEAD /laporan/evaluasi-master [laporan.evaluasi-master]`<br>`GET\|HEAD /laporan/biaya-tinta [laporan.biaya-tinta]`<br>`GET\|HEAD /laporan/hpp [laporan.hpp]`<br>`GET\|HEAD /laporan/job-costing [laporan.job-costing]`<br>`GET\|HEAD /laporan/profitabilitas [laporan.profitabilitas]`<br>`GET\|HEAD /laporan/biaya-desain [laporan.biaya-desain]`<br>`GET\|HEAD /akun [akun.index]`<br>`GET\|HEAD /akuntansi/jurnal [akuntansi.jurnal]`<br>`GET\|HEAD /accounting-period [accounting-period.index]`<br>`GET\|HEAD /jersey/create [jersey.orders.create]`<br>`GET\|HEAD /pengaturan-tarif-listrik [tarif-listrik.index]`<br>`GET\|HEAD /pengaturan-aplikasi/tema [pengaturan-aplikasi.tema.index]`<br>`GET\|HEAD /pengaturan-desainer [desainer.pengaturan]`<br>`GET\|HEAD /pengaturan-jam-kerja [jam-kerja.index]`<br>`GET\|HEAD /menu-editor [menu-editor.index]`<br>`GET\|HEAD /setting/landing-page-builder [landing-page-builder.index]`<br>`GET\|HEAD /approval [approval.index]`<br>`GET\|HEAD /log-aktivitas [audit-log.index]`<br>`GET\|HEAD /log-aplikasi [log-aplikasi.index]`<br>`GET\|HEAD /backup [backup.index]`<br>`POST /profil/foto [profil.foto.upload]`<br>`GET\|HEAD /kasir/monitoring [kasir.index]`<br>`url: /`<br>`url: /dashboard`<br>`url: /bahan-baku`<br>`url: /kartu-stok`<br>`url: /purchase-request`<br>`url: /purchase-order`<br>`url: /kedatangan-bahan`<br>`url: /qc`<br>`url: /waste`<br>`url: /satuan`<br>`url: /mesin`<br>`url: /konsumen`<br>`url: /produk`<br>`url: /finishing`<br>`url: /setting-harga`<br>`url: /harga-promo`<br>`url: /supplier`<br>`url: /kasir/monitoring`<br>`url: /kasir/kelola-kas`<br>`url: /quotation`<br>`url: /bank`<br>`url: /karyawan`<br>`url: /jersey`<br>`url: /jersey/master`<br>`url: /jersey/keuangan`<br>`url: /users`<br>`url: /setting-akses`<br>`url: /pengaturan-aplikasi`<br>`url: logout`<br>`url: /kasir/check-pembayaran`<br>`url: /sinyal` | 2 | 0 | — |
| 112 | `log-aplikasi/index.blade.php` | `GET\|HEAD /log-aplikasi [log-aplikasi.index]` | 1 | 0 | — |
| 113 | `login.blade.php` | `GET\|HEAD /baca/{slug} [publik.baca]`<br>`url: /` | 0 | 0 | — |
| 114 | `master/akun/index.blade.php` | `GET\|HEAD /akuntansi/jurnal [akuntansi.jurnal]`<br>`POST /akun [akun.store]`<br>`url: /akun` | 2 | 0 | x-modal#akun-tambah ("Tambah Akun") → POST /akun [akun.store]; x-modal#akun-edit ("Edit Akun") |
| 115 | `master/bahan/index.blade.php` | `GET\|HEAD /bahan-baku [bahan.index]`<br>`POST /bahan-baku/bulk-delete [bahan.bulk-delete]`<br>`GET\|HEAD /kartu-stok [kartu-stok.index]`<br>`POST /bahan-baku [bahan.store]`<br>`url: /bahan-baku` | 3 | 0 | x-modal#bahan ("Registrasi Material") → GET\|HEAD /kartu-stok [kartu-stok.index] |
| 116 | `master/bank/index.blade.php` | `GET\|HEAD /bank [bank.index]`<br>`DELETE /bank/{bank} [bank.destroy]`<br>`POST /bank [bank.store]`<br>`url: /bank` | 4 | 0 | x-modal#bank-tambah ("Tambah Bank") → POST /bank [bank.store]; x-modal#bank-edit ("Edit Bank") |
| 117 | `master/golongan/index.blade.php` | `GET\|HEAD /golongan [golongan.index]`<br>`DELETE /golongan/{golongan} [golongan.destroy]`<br>`POST /golongan [golongan.store]`<br>`url: /golongan` | 4 | 0 | x-modal#? ("?") → POST /golongan [golongan.store]; x-modal#golongan-edit ("Edit Golongan") |
| 118 | `master/gudang/index.blade.php` | `GET\|HEAD /gudang [gudang.index]`<br>`DELETE /gudang/{gudang} [gudang.destroy]`<br>`POST /gudang [gudang.store]`<br>`url: /gudang` | 4 | 0 | x-modal#? ("?") → POST /gudang [gudang.store]; x-modal#gudang-edit ("Edit Gudang") |
| 119 | `master/harga-promo/index.blade.php` | `GET\|HEAD /harga-promo [harga-promo.index]`<br>`PATCH /harga-promo/{id}/toggle [harga-promo.toggle]`<br>`DELETE /harga-promo/{id} [harga-promo.destroy]`<br>`POST /harga-promo [harga-promo.store]`<br>`url: harga-promo` | 5 | 0 | x-modal#tambah-promo ("Buat Harga Promo") → POST /harga-promo [harga-promo.store]; x-modal#edit-promo ("Perbarui Harga Promo") |
| 120 | `master/harga_siap_cetak/index.blade.php` | `GET\|HEAD /harga-siap-cetak [harga-siap-cetak.index]`<br>`url: /harga-siap-cetak` | 1 | 0 | x-modal#harga-sc ("Harga File Siap Cetak") |
| 121 | `master/jasa/index.blade.php` | `GET\|HEAD /jasa [jasa.index]`<br>`DELETE /jasa/{jasa} [jasa.destroy]`<br>`POST /jasa [jasa.store]`<br>`PATCH /jasa-harga/{id} [jasa.harga.update]`<br>`POST /jasa/{id}/harga [jasa.harga.store]`<br>`url: /jasa`<br>`url: /jasa-harga` | 8 | 0 | x-modal#jasa-tambah ("Tambah Jasa") → POST /jasa [jasa.store]; x-modal#jasa-edit ("Edit Jasa"); x-modal#? ("?") → PATCH /jasa-harga/{id} [jasa.harga.update], POST /jasa/{id}/harga [jasa.harga.store] |
| 122 | `master/jenis-bahan/index.blade.php` | `GET\|HEAD /jenis-bahan [jenis-bahan.index]`<br>`DELETE /jenis-bahan/{jenis_bahan} [jenis-bahan.destroy]`<br>`POST /jenis-bahan [jenis-bahan.store]`<br>`url: /jenis-bahan` | 4 | 0 | x-modal#? ("?") → POST /jenis-bahan [jenis-bahan.store]; x-modal#jenis-bahan-edit ("Edit Jenis Bahan") |
| 123 | `master/karyawan/index.blade.php` | `POST /karyawan/store [karyawan.store]`<br>`url: /karyawan`<br>`url: karyawan/delete/`<br>`url: karyawan/update/` | 4 | 0 | x-modal#? ("?") → url: karyawan/update/; x-modal#? ("?") → POST /karyawan/store [karyawan.store] |
| 124 | `master/kategori-kas-kecil/index.blade.php` | `GET\|HEAD /kategori-kas-kecil [kategori-kas-kecil.index]`<br>`DELETE /kategori-kas-kecil/{kategori_kas_kecil} [kategori-kas-kecil.destroy]`<br>`POST /kategori-kas-kecil [kategori-kas-kecil.store]`<br>`url: /kategori-kas-kecil` | 3 | 0 | x-modal#? ("?") → POST /kategori-kas-kecil [kategori-kas-kecil.store] |
| 125 | `master/kategori/index.blade.php` | `GET\|HEAD /kategori [kategori.index]`<br>`DELETE /kategori/{kategori} [kategori.destroy]`<br>`POST /kategori [kategori.store]`<br>`url: /kategori` | 3 | 0 | x-modal#? ("?") → POST /kategori [kategori.store] |
| 126 | `master/konsumen/_field.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 127 | `master/konsumen/index.blade.php` | `GET\|HEAD /konsumen [konsumen.index]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /konsumen/{id}/timeline [konsumen.timeline]`<br>`DELETE /konsumen/{konsuman} [konsumen.destroy]`<br>`POST /konsumen [konsumen.store]`<br>`GET\|HEAD /konsumen/cek-duplikat [konsumen.cek-duplikat]`<br>`url: /konsumen` | 4 | 0 | x-modal#tambah-konsumen ("Input Konsumen Baru") → POST /konsumen [konsumen.store]; x-modal#edit-konsumen ("Perbarui Data Konsumen") |
| 128 | `master/merk/index.blade.php` | `GET\|HEAD /merk [merk.index]`<br>`DELETE /merk/{merk} [merk.destroy]`<br>`POST /merk [merk.store]`<br>`url: /merk` | 4 | 0 | x-modal#? ("?") → POST /merk [merk.store]; x-modal#merk-edit ("Edit Merek") |
| 129 | `master/mesin/index.blade.php` | `GET\|HEAD /mesin [mesin.index]`<br>`url: mesin/`<br>`url: mesin` | 4 | 0 | x-modal#? ("?") → url: mesin/; x-modal#? ("?") → url: mesin |
| 130 | `master/pendukung/index.blade.php` | `POST /mesin [mesin.store]`<br>`POST /kategori [kategori.store]` | 2 | 0 | — |
| 131 | `master/platform-belanja/index.blade.php` | `POST /platform-belanja [platform-belanja.store]`<br>`PUT /platform-belanja/{id} [platform-belanja.update]`<br>`PATCH /platform-belanja/{id}/toggle [platform-belanja.toggle]`<br>`DELETE /platform-belanja/{id} [platform-belanja.destroy]` | 4 | 0 | — |
| 132 | `master/produk/index.blade.php` | `GET\|HEAD /produk [produk.index]`<br>`PATCH /produk/{id}/toggle-status [produk.toggle-status]`<br>`DELETE /produk/{produk} [produk.destroy]`<br>`POST /produk [produk.store]`<br>`url: /produk` | 4 | 0 | x-modal#produk ("Product Engineering") → POST /produk [produk.store] |
| 133 | `master/satuan/index.blade.php` | `GET\|HEAD /bahan-baku [bahan.index]`<br>`GET\|HEAD /satuan [satuan.index]`<br>`DELETE /satuan/{satuan} [satuan.destroy]`<br>`POST /satuan [satuan.store]`<br>`url: /satuan` | 3 | 0 | x-modal#? ("?") |
| 134 | `master/setting_harga/cetak.blade.php` | `GET\|HEAD /setting-harga [setting-harga.index]`<br>`GET\|HEAD /setting-harga/cetak [setting-harga.cetak]` | 1 | 0 | — |
| 135 | `master/setting_harga/index.blade.php` | `GET\|HEAD /setting-harga/cetak [setting-harga.cetak]`<br>`GET\|HEAD /harga-promo [harga-promo.index]`<br>`GET\|HEAD /setting-harga [setting-harga.index]`<br>`POST /setting-harga/{id_produk}/tier [setting-harga.tier.store]`<br>`PATCH /setting-harga-tier/{id} [setting-harga.tier.update]`<br>`url: /setting-harga-tier`<br>`url: /setting-harga` | 5 | 0 | x-modal#? ("?") → POST /setting-harga/{id_produk}/tier [setting-harga.tier.store], PATCH /setting-harga-tier/{id} [setting-harga.tier.update] |
| 136 | `master/supplier/index.blade.php` | `GET\|HEAD /supplier [supplier.index]`<br>`GET\|HEAD /kedatangan-bahan [kedatangan-bahan.index]`<br>`DELETE /supplier/{supplier} [supplier.destroy]`<br>`POST /supplier [supplier.store]`<br>`url: /supplier` | 4 | 0 | x-modal#tambah-supplier ("Input Pemasok Baru") → POST /supplier [supplier.store]; x-modal#edit-supplier ("Perbarui Data Pemasok") |
| 137 | `master/user/index.blade.php` | `GET\|HEAD /users/{id}/akses [akses.user]`<br>`POST /users/aktifkan/{id} [users.aktifkan]`<br>`POST /users/nonaktifkan/{id} [users.nonaktifkan]`<br>`POST /users/store [users.store]`<br>`url: /users/delete/`<br>`url: /users/update` | 5 | 0 | x-modal#user-tambah ("Tambah Pengguna") → POST /users/store [users.store]; x-modal#user-edit ("Edit Pengguna") |
| 138 | `masuk.blade.php` | `url: login` | 1 | 0 | — |
| 139 | `monitoring_cetak/index.blade.php` | `GET\|HEAD /spk [spk.index]` | 1 | 0 | dialog/manual: `modal-pasangan` |
| 140 | `monitoring_cetak/pending_migration.blade.php` | `GET\|HEAD /dashboard [dashboard]` | 0 | 0 | — |
| 141 | `partials/command-palette.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | dialog/manual: `palette`, `palette-daftar` |
| 142 | `partials/dashboard-info-terbaru.blade.php` | `GET\|HEAD /dashboard [dashboard]`<br>`GET\|HEAD /postingan/{slug} [postingan.show]` | 0 | 0 | — |
| 143 | `partials/dashboard-tab.blade.php` | `GET\|HEAD /dashboard [dashboard]` | 0 | 0 | — |
| 144 | `partials/divisi-tabs.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 145 | `partials/image-compress-script.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 146 | `partials/modal-pelunasan-hutang.blade.php` | `GET\|HEAD /pembelian-bahan/pelunasan-info [pembelian.pelunasan-info]` | 1 | 0 | x-modal#pelunasan-hutang ("Pelunasan Hutang Pemasok") |
| 147 | `partials/nama-barang-jersey-script.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 148 | `partials/print-header.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 149 | `partials/print-report-footer.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 150 | `partials/print-report-header.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 151 | `partials/print-report-table.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 152 | `partials/print-style.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 153 | `partials/quick-picker.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | dialog/manual: `modal-quick-picker` |
| 154 | `partials/rupiah-format-script.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 155 | `partials/spk-print-style.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 1 | — |
| 156 | `partials/spk-print-toolbar.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 157 | `partials/supplier-baru-modal.blade.php` | `url: /supplier/store-ajax` | 0 | 0 | x-modal#supplier-baru ("Input Pemasok Baru") |
| 158 | `partials/tooltip-script.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 159 | `pembelian-bahan/create.blade.php` | `POST /pembelian-bahan [pembelian-bahan.store]`<br>`url: /pembelian-bahan/kedatangan-detail` | 1 | 0 | x-modal#sj-picker ("Pilih Surat Jalan"); dialog/manual: `sj-picker` |
| 160 | `pembelian-bahan/edit.blade.php` | `PUT\|PATCH /pembelian-bahan/{pembelian_bahan} [pembelian-bahan.update]`<br>`GET\|HEAD /pembelian-bahan [pembelian-bahan.index]` | 1 | 0 | — |
| 161 | `pembelian-bahan/index.blade.php` | `GET\|HEAD /pembelian-bahan/create [pembelian-bahan.create]`<br>`GET\|HEAD /pembelian-bahan [pembelian-bahan.index]`<br>`POST /pembelian-bahan/bulk-delete [pembelian-bahan.bulk-delete]`<br>`GET\|HEAD /pembelian-bahan/{pembelian_bahan}/edit [pembelian-bahan.edit]`<br>`GET\|HEAD /pembelian-bahan/{pembelian_bahan} [pembelian-bahan.show]`<br>`url: pembelian-bahan/pelunasan`<br>`url: pembelian-bahan` | 2 | 0 | — |
| 162 | `pembelian-bahan/print.blade.php` | `GET\|HEAD /pembelian-bahan/{id}/cetak/{format?} [pembelian-bahan.cetak]` | 0 | 0 | — |
| 163 | `pembelian-bahan/show.blade.php` | `GET\|HEAD /pembelian-bahan [pembelian-bahan.index]`<br>`GET\|HEAD /pembelian-bahan/{id}/cetak/{format?} [pembelian-bahan.cetak]`<br>`POST /pembelian-bahan/pembayaran/{idPembayaran}/void [pembelian.void-pembayaran]` | 1 | 0 | — |
| 164 | `pengaturan/aplikasi.blade.php` | `GET\|HEAD /pengaturan-aplikasi/tema [pengaturan-aplikasi.tema.index]`<br>`GET\|HEAD /pengaturan-aplikasi/topbar [pengaturan-aplikasi.topbar.index]`<br>`GET\|HEAD /pengaturan-tarif-listrik [tarif-listrik.index]`<br>`POST /pengaturan-aplikasi [pengaturan-aplikasi.update]`<br>`GET\|HEAD /pengaturan-jam-kerja [jam-kerja.index]`<br>`GET\|HEAD /pengaturan-aplikasi/preview-nota [pengaturan-aplikasi.preview-nota]` | 1 | 1 | — |
| 165 | `pengaturan/desainer.blade.php` | `PUT /pengaturan-desainer/kelas/{id} [desainer.kelas.update]`<br>`DELETE /pengaturan-desainer/kelas/{id} [desainer.kelas.destroy]`<br>`POST /pengaturan-desainer/kelas [desainer.kelas.store]`<br>`POST /pengaturan-desainer/anggota/{idUser} [desainer.anggota]` | 4 | 0 | — |
| 166 | `pengaturan/jam-kerja.blade.php` | `POST /pengaturan-jam-kerja [jam-kerja.update]` | 1 | 0 | — |
| 167 | `pengaturan/landing-page-builder.blade.php` | `GET\|HEAD /setting/landing-page-builder/draft [landing-page-builder.draft.show]`<br>`PUT /setting/landing-page-builder/draft [landing-page-builder.draft.save]`<br>`POST /setting/landing-page-builder/publish [landing-page-builder.publish]`<br>`GET\|HEAD /setting/landing-page-builder/preview/draft [landing-page-builder.preview.draft]`<br>`GET\|HEAD /setting/landing-page-builder/revisions [landing-page-builder.revisions.list]`<br>`POST /setting/landing-page-builder/revisions/{revisionNumber}/restore [landing-page-builder.revisions.restore]`<br>`GET\|HEAD /setting/landing-page-builder/media [landing-page-builder.media.list]`<br>`POST /setting/landing-page-builder/media [landing-page-builder.media.upload]`<br>`DELETE /setting/landing-page-builder/media/{id} [landing-page-builder.media.delete]`<br>`url: storage` | 0 | 31 | dialog/manual: `version-history-modal`, `media-modal`, `close-media-modal` |
| 168 | `pengaturan/landing-page-preview-iframe.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 169 | `pengaturan/landing-page-preview.blade.php` | `GET\|HEAD /setting/landing-page-builder/preview/draft/iframe [landing-page-builder.preview.draft.iframe]` | 0 | 0 | — |
| 170 | `pengaturan/menu-editor.blade.php` | `POST /menu-editor/tambah [menu-editor.store]`<br>`POST /menu-editor [menu-editor.update]`<br>`DELETE /menu-editor/{id} [menu-editor.destroy]` | 3 | 0 | — |
| 171 | `pengaturan/partials/footer-render.blade.php` | `GET\|HEAD /landing-page [landing-page.public]`<br>`url: /` | 0 | 2 | — |
| 172 | `pengaturan/partials/renderer-styles.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 173 | `pengaturan/partials/scroll-reveal.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 174 | `pengaturan/partials/section-render.blade.php` | `GET\|HEAD /baca/{slug} [publik.baca]`<br>`url: /` | 0 | 8 | — |
| 175 | `pengaturan/partials/smooth-scroll.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 176 | `pengaturan/tarif-listrik.blade.php` | `POST /pengaturan-tarif-listrik/impor [tarif-listrik.impor]`<br>`POST /pengaturan-tarif-listrik/titik [tarif-listrik.titik.simpan]`<br>`POST /pengaturan-tarif-listrik/titik/terapkan [tarif-listrik.titik.terapkan]`<br>`POST /pengaturan-tarif-listrik/titik/tambah [tarif-listrik.titik.tambah]`<br>`POST /pengaturan-tarif-listrik/titik/hapus [tarif-listrik.titik.hapus]`<br>`POST /pengaturan-tarif-listrik/mesin [tarif-listrik.mesin.simpan]`<br>`POST /pengaturan-tarif-listrik/mesin/gabung [tarif-listrik.mesin.gabung]`<br>`POST /pengaturan-tarif-listrik/overhead [tarif-listrik.overhead.simpan]`<br>`POST /pengaturan-tarif-listrik/overhead/hapus [tarif-listrik.overhead.hapus]`<br>`POST /pengaturan-tarif-listrik/overhead/tambah [tarif-listrik.overhead.tambah]`<br>`POST /pengaturan-tarif-listrik [tarif-listrik.update]`<br>`url: /mesin`<br>`url: /produk?search=` | 10 | 0 | — |
| 177 | `pengaturan/tema.blade.php` | `POST /pengaturan-aplikasi/tema [pengaturan-aplikasi.tema.update]` | 1 | 0 | — |
| 178 | `pengaturan/topbar.blade.php` | `POST /pengaturan-aplikasi/topbar [pengaturan-aplikasi.topbar.update]` | 1 | 0 | — |
| 179 | `penjualan-barang/create.blade.php` | `POST /penjualan-barang/store [penjualan-barang.store]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]`<br>`url: /konsumen/store-ajax` | 1 | 0 | x-modal#konsumen-baru ("Daftar Konsumen Baru") |
| 180 | `penjualan/create.blade.php` | `GET\|HEAD /penjualan/{id} [penjualan.show]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /konsumen/cek-duplikat [konsumen.cek-duplikat]`<br>`POST /penjualan/upload-thumbnail [penjualan.upload-thumbnail]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]`<br>`POST /penjualan/{id}/tambah-item [penjualan.tambah-item]`<br>`POST /penjualan/{id}/update-item [penjualan.update-item]`<br>`POST /penjualan/store [penjualan.store]`<br>`url: /konsumen/store-ajax`<br>`url: /api/penjualan/produk`<br>`url: /api/penjualan/get-harga-finishing`<br>`url: /api/penjualan/get-harga`<br>`url: /api/penjualan/check-stok`<br>`url: /api/penjualan/get-harga-jasa` | 0 | 0 | x-modal#konsumen-baru ("Daftar Konsumen Baru") |
| 181 | `penjualan/edit-approval.blade.php` | `GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /penjualan/edit-nota/approval [penjualan.edit-approval]`<br>`url: /penjualan/edit-nota` | 2 | 0 | x-modal#tolak-edit ("Tolak Permintaan Edit") |
| 182 | `penjualan/riwayat.blade.php` | `GET\|HEAD /penjualan/edit-nota/approval [penjualan.edit-approval]`<br>`GET\|HEAD /penjualan/kasir [penjualan.create]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /penjualan/{id} [penjualan.show]`<br>`GET\|HEAD /kasir/print-opsi/{id} [kasir.print-opsi]` | 1 | 0 | — |
| 183 | `penjualan/show.blade.php` | `GET\|HEAD /berkas-order/{idTransaksi} [berkas-order.show]`<br>`GET\|HEAD /penjualan/riwayat [penjualan.riwayat]`<br>`GET\|HEAD /kasir/print-opsi/{id} [kasir.print-opsi]`<br>`GET\|HEAD /spk/nota/{id}/print/{format?} [spk.print-nota]`<br>`GET\|HEAD /penjualan/kasir [penjualan.create]`<br>`GET\|HEAD /spk-desain/{id} [spk.desain]`<br>`POST /penjualan/{id}/batalkan-item [penjualan.batalkan-item]`<br>`PATCH /penjualan/{id}/batalkan-nota [penjualan.batalkan-nota]` | 0 | 0 | — |
| 184 | `postingan/_daftar.blade.php` | `GET\|HEAD /postingan [postingan.index]`<br>`GET\|HEAD /postingan/create [postingan.create]`<br>`GET\|HEAD /postingan/{slug} [postingan.show]`<br>`GET\|HEAD /postingan/{id}/edit [postingan.edit]`<br>`DELETE /postingan/{id} [postingan.destroy]` | 2 | 0 | — |
| 185 | `postingan/form.blade.php` | `GET\|HEAD /postingan/{slug} [postingan.show]`<br>`GET\|HEAD /postingan [postingan.index]`<br>`PUT /postingan/{id} [postingan.update]`<br>`POST /postingan [postingan.store]`<br>`POST /postingan/unggah-gambar [postingan.unggah]` | 1 | 1 | — |
| 186 | `postingan/index.blade.php` | `GET\|HEAD /postingan [postingan.index]` | 0 | 0 | — |
| 187 | `postingan/show.blade.php` | `GET\|HEAD /postingan [postingan.index]`<br>`GET\|HEAD /dashboard [dashboard]`<br>`GET\|HEAD /postingan/{slug} [postingan.show]`<br>`GET\|HEAD /postingan/{id}/edit [postingan.edit]`<br>`DELETE /postingan/{id} [postingan.destroy]` | 1 | 1 | — |
| 188 | `produksi/bukti-selesai.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 189 | `produksi/index.blade.php` | `GET\|HEAD /produksi/cek-antrian-baru [produksi.cek-antrian-baru]`<br>`GET\|HEAD /spk [spk.index]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`PATCH /produksi/{id}/simpan-qty [produksi.simpan-qty]`<br>`GET\|HEAD /spk/{id}/print/{format?} [spk.print]`<br>`GET\|HEAD /produksi/{id}/bukti-selesai/{format?} [produksi.bukti-selesai]`<br>`GET\|HEAD /spk-desain/{id} [spk.desain]`<br>`POST /produksi/pemakaian-bersama [produksi.pemakaian-bersama]`<br>`url: produksi` | 4 | 0 | x-modal#modalBahanAktual ("Bahan Aktual Produksi"); x-modal#modalPemakaianBersama ("Catat Pemakaian Bersama") → POST /produksi/pemakaian-bersama [produksi.pemakaian-bersama]; dialog/manual: `modalBahanAktual`, `modalPemakaianBersama` |
| 190 | `publik/_kartu.blade.php` | `GET\|HEAD /baca/{slug} [publik.baca]` | 0 | 0 | — |
| 191 | `publik/baca.blade.php` | `GET\|HEAD /landing-page [landing-page.public]`<br>`GET\|HEAD /baca/{slug} [publik.baca]`<br>`url: /` | 0 | 1 | — |
| 192 | `publik/katalog-produk.blade.php` | `url: /`<br>`url: /katalog-produk`<br>`url: /katalog-produk/` | 0 | 0 | — |
| 193 | `publik/lacak-nota.blade.php` | `POST /lacak-nota [lacak.cari]` | 2 | 0 | — |
| 194 | `publik/layout-artikel.blade.php` | `GET\|HEAD /landing-page [landing-page.public]`<br>`GET\|HEAD / [beranda]`<br>`url: /`<br>`url: login` | 1 | 1 | — |
| 195 | `publik/layout-masuk.blade.php` | `GET\|HEAD /manifest.webmanifest [pwa.manifest]`<br>`GET\|HEAD /sw.js [pwa.sw]`<br>`GET\|HEAD / [beranda]`<br>`url: login` | 0 | 0 | — |
| 196 | `publik/layout.blade.php` | `url: /`<br>`url: login` | 1 | 0 | — |
| 197 | `publik/partials/theme-vars.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 1 | — |
| 198 | `purchase-order/form.blade.php` | `PATCH /purchase-order/{purchaseOrder} [purchase-order.update]`<br>`POST /purchase-order [purchase-order.store]`<br>`PATCH /purchase-order/{purchaseOrder}/terbitkan [purchase-order.terbitkan]`<br>`DELETE /purchase-order/{purchaseOrder} [purchase-order.destroy]`<br>`PATCH /purchase-order/{purchaseOrder}/batalkan [purchase-order.batalkan]`<br>`GET\|HEAD /kedatangan-bahan/{kedatangan_bahan}/edit [kedatangan-bahan.edit]`<br>`POST /purchase-order/{purchaseOrder}/kedatangan [purchase-order.kedatangan]` | 5 | 0 | — |
| 199 | `purchase-order/index.blade.php` | `GET\|HEAD /purchase-order/create [purchase-order.create]`<br>`GET\|HEAD /purchase-order/{purchaseOrder}/edit [purchase-order.edit]` | 1 | 0 | — |
| 200 | `purchase-request/form.blade.php` | `PATCH /purchase-request/{purchaseRequest} [purchase-request.update]`<br>`POST /purchase-request [purchase-request.store]`<br>`PATCH /purchase-request/{purchaseRequest}/ajukan [purchase-request.ajukan]`<br>`DELETE /purchase-request/{purchaseRequest} [purchase-request.destroy]` | 3 | 0 | — |
| 201 | `purchase-request/index.blade.php` | `GET\|HEAD /purchase-request/create [purchase-request.create]`<br>`GET\|HEAD /purchase-order/create [purchase-order.create]`<br>`GET\|HEAD /purchase-request/{purchaseRequest}/edit [purchase-request.edit]` | 1 | 0 | — |
| 202 | `qc/create.blade.php` | `POST /qc [qc.store]` | 1 | 0 | — |
| 203 | `qc/index.blade.php` | `GET\|HEAD /qc/create [qc.create]`<br>`POST /qc/rework/{id}/proses [qc.rework.proses]`<br>`POST /qc/rework/{id}/tutup [qc.rework.tutup]` | 2 | 0 | — |
| 204 | `quotation/form.blade.php` | `PATCH /quotation/{quotation} [quotation.update]`<br>`POST /quotation [quotation.store]`<br>`DELETE /quotation/{quotation} [quotation.destroy]`<br>`GET\|HEAD /quotation/{quotation}/cetak [quotation.cetak]`<br>`PATCH /quotation/{quotation}/kirim [quotation.kirim]`<br>`PATCH /quotation/{quotation}/tanggapi [quotation.tanggapi]`<br>`POST /quotation/{quotation}/buat-nota [quotation.buat-nota]`<br>`GET\|HEAD /penjualan/{id} [penjualan.show]`<br>`GET\|HEAD /konsumen/search-ajax [konsumen.search-ajax]` | 6 | 0 | — |
| 205 | `quotation/index.blade.php` | `GET\|HEAD /quotation/create [quotation.create]`<br>`GET\|HEAD /quotation/{quotation}/edit [quotation.edit]` | 1 | 0 | — |
| 206 | `quotation/print.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 1 | — |
| 207 | `spk/_qr-script.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 208 | `spk/_spk-sheet.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 209 | `spk/index.blade.php` | `GET\|HEAD /spk/cek-antrian-baru [spk.cek-antrian-baru]`<br>`GET\|HEAD /produksi [produksi.index]`<br>`GET\|HEAD /spk [spk.index]`<br>`GET\|HEAD /berkas-order/{idTransaksi} [berkas-order.show]`<br>`POST /spk/bulk-urgent [spk.bulk-urgent]`<br>`GET\|HEAD /spk/nota/{id}/print/{format?} [spk.print-nota]`<br>`GET\|HEAD /spk/{id}/print/{format?} [spk.print]`<br>`GET\|HEAD /spk-desain/{id} [spk.desain]`<br>`POST /spk/bulk-ambil [spk.bulk-ambil]`<br>`url: spk` | 2 | 0 | — |
| 210 | `spk/print-lengkap.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 211 | `spk/print-semua.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 212 | `spk/print.blade.php` | — (tidak ada endpoint langsung dari source) | 0 | 0 | — |
| 213 | `stock-opname/create.blade.php` | `POST /stock-opname [stock-opname.store]` | 1 | 0 | — |
| 214 | `stock-opname/edit.blade.php` | `PATCH /stock-opname/{stockOpname} [stock-opname.update-details]`<br>`PATCH /stock-opname/{stockOpname}/ajukan [stock-opname.ajukan]` | 1 | 0 | — |
| 215 | `stock-opname/index.blade.php` | `GET\|HEAD /stock-opname/create [stock-opname.create]`<br>`GET\|HEAD /stock-opname/{stockOpname}/edit [stock-opname.edit]`<br>`DELETE /stock-opname/{stockOpname} [stock-opname.destroy]` | 2 | 0 | — |
| 216 | `waste/create.blade.php` | `GET\|HEAD /waste/create [waste.create]`<br>`POST /waste [waste.store]` | 2 | 0 | — |
| 217 | `waste/index.blade.php` | `GET\|HEAD /waste/create [waste.create]` | 1 | 0 | — |

### 5.3 Daftar modal `<x-modal>` beserta endpoint

| # | File | Modal id | Judul | Endpoint di dalam modal |
|---:|---|---|---|---|
| 1 | `accounting-period/index.blade.php` | `tutup-periode` | Tutup Periode Akuntansi | `PATCH /accounting-period/tutup [accounting-period.tutup]` |
| 2 | `analisis/biaya-tinta.blade.php` | `pengaturan-tinta` | Pengaturan Pemakaian Tinta | `POST /laporan/biaya-tinta/pengaturan [laporan.biaya-tinta.simpan]` |
| 3 | `approval/index.blade.php` | `tolak-approval` | Tolak Pengajuan | — |
| 4 | `finishing/index.blade.php` | `?` | ? | `PATCH /finishing-harga/{id} [finishing.harga.update]`<br>`POST /finishing/{id}/harga [finishing.harga.store]` |
| 5 | `finishing/index.blade.php` | `tambah-finishing` | Finishing Baru | `POST /finishing [finishing.store]` |
| 6 | `finishing/index.blade.php` | `edit-finishing` | Perbarui Finishing | — |
| 7 | `jasa-jahit/index.blade.php` | `penjahit-buat` | Penjahit Baru | `POST /jasa-jahit/penjahit [jasa-jahit.penjahit.store]` |
| 8 | `jasa-jahit/index.blade.php` | `penjahit-ubah` | Ubah Penjahit | — |
| 9 | `jasa-jahit/index.blade.php` | `jahit-{{ $mode }}` | $judul | — |
| 10 | `jasa-jahit/index.blade.php` | `bayar-penjahit` | Bayar Penjahit | `POST /jasa-jahit/bayar [jasa-jahit.bayar]` |
| 11 | `jasa-jahit/index.blade.php` | `jahit-jersey` | Catat Jahit Jersey | `POST /jasa-jahit/catat-jersey [jasa-jahit.catat-jersey.store]` |
| 12 | `jasa-jahit/index.blade.php` | `jahit-catat` | Catat Jahit Nota | `POST /jasa-jahit/catat [jasa-jahit.catat.store]` |
| 13 | `jersey/master/index.blade.php` | `edit-simple` | Ubah Data | — |
| 14 | `jersey/master/index.blade.php` | `edit-komponen-scope` | Cakupan Komponen | — |
| 15 | `jersey/master/index.blade.php` | `edit-ukuran` | Ubah Ukuran | — |
| 16 | `jersey/master/index.blade.php` | `edit-harga` | Ubah Tier Harga | — |
| 17 | `jersey/orders/show.blade.php` | `tambah-susulan` | Tambah Barang Susulan | `POST /jersey/{order}/lines/susulan [jersey.orders.lines.susulan]` |
| 18 | `jersey/orders/show.blade.php` | `tambah-pembayaran` | Catat Pembayaran | `POST /jersey/keuangan/{order}/bayar [jersey.keuangan.bayar.store]` |
| 19 | `kartu_stok/index.blade.php` | `penyesuaian-stok` | Penyesuaian Stok | `POST /kartu-stok/adjustment [kartu-stok.adjustment]` |
| 20 | `kasir/form_pembayaran.blade.php` | `custom-harga` | Custom Harga | — |
| 21 | `kasir/kelola_kas.blade.php` | `kas-manual` | Alur Kas Kasir | `POST /kasir/kas-manual [kasir.kas-manual.store]` |
| 22 | `kasir/kelola_kas.blade.php` | `koreksi-metode` | Koreksi Metode Pembayaran | `POST /kasir/bayar/{idPembayaran}/koreksi-metode [kasir.bayar.koreksi-metode]` |
| 23 | `kasir/monitoring_transaksi.blade.php` | `scan-barcode` | Scan Barcode SPK / Nota | — |
| 24 | `kedatangan-bahan/create.blade.php` | `bahan-search` | Cari Bahan Baku | — |
| 25 | `konsumen-deposit/index.blade.php` | `?` | ? | `POST /konsumen-deposit [konsumen-deposit.store]` |
| 26 | `konsumen-deposit/index.blade.php` | `deposit-kembali` | Kembalikan Uang Deposit | `POST /konsumen-deposit/kembalikan [konsumen-deposit.kembalikan]` |
| 27 | `master/akun/index.blade.php` | `akun-tambah` | Tambah Akun | `POST /akun [akun.store]` |
| 28 | `master/akun/index.blade.php` | `akun-edit` | Edit Akun | — |
| 29 | `master/bahan/index.blade.php` | `bahan` | Registrasi Material | `GET\|HEAD /kartu-stok [kartu-stok.index]` |
| 30 | `master/bank/index.blade.php` | `bank-tambah` | Tambah Bank | `POST /bank [bank.store]` |
| 31 | `master/bank/index.blade.php` | `bank-edit` | Edit Bank | — |
| 32 | `master/golongan/index.blade.php` | `?` | ? | `POST /golongan [golongan.store]` |
| 33 | `master/golongan/index.blade.php` | `golongan-edit` | Edit Golongan | — |
| 34 | `master/gudang/index.blade.php` | `?` | ? | `POST /gudang [gudang.store]` |
| 35 | `master/gudang/index.blade.php` | `gudang-edit` | Edit Gudang | — |
| 36 | `master/harga-promo/index.blade.php` | `tambah-promo` | Buat Harga Promo | `POST /harga-promo [harga-promo.store]` |
| 37 | `master/harga-promo/index.blade.php` | `edit-promo` | Perbarui Harga Promo | — |
| 38 | `master/harga_siap_cetak/index.blade.php` | `harga-sc` | Harga File Siap Cetak | — |
| 39 | `master/jasa/index.blade.php` | `jasa-tambah` | Tambah Jasa | `POST /jasa [jasa.store]` |
| 40 | `master/jasa/index.blade.php` | `jasa-edit` | Edit Jasa | — |
| 41 | `master/jasa/index.blade.php` | `?` | ? | `PATCH /jasa-harga/{id} [jasa.harga.update]`<br>`POST /jasa/{id}/harga [jasa.harga.store]` |
| 42 | `master/jenis-bahan/index.blade.php` | `?` | ? | `POST /jenis-bahan [jenis-bahan.store]` |
| 43 | `master/jenis-bahan/index.blade.php` | `jenis-bahan-edit` | Edit Jenis Bahan | — |
| 44 | `master/karyawan/index.blade.php` | `?` | ? | `url: karyawan/update/` |
| 45 | `master/karyawan/index.blade.php` | `?` | ? | `POST /karyawan/store [karyawan.store]` |
| 46 | `master/kategori-kas-kecil/index.blade.php` | `?` | ? | `POST /kategori-kas-kecil [kategori-kas-kecil.store]` |
| 47 | `master/kategori/index.blade.php` | `?` | ? | `POST /kategori [kategori.store]` |
| 48 | `master/konsumen/index.blade.php` | `tambah-konsumen` | Input Konsumen Baru | `POST /konsumen [konsumen.store]` |
| 49 | `master/konsumen/index.blade.php` | `edit-konsumen` | Perbarui Data Konsumen | — |
| 50 | `master/merk/index.blade.php` | `?` | ? | `POST /merk [merk.store]` |
| 51 | `master/merk/index.blade.php` | `merk-edit` | Edit Merek | — |
| 52 | `master/mesin/index.blade.php` | `?` | ? | `url: mesin/` |
| 53 | `master/mesin/index.blade.php` | `?` | ? | `url: mesin` |
| 54 | `master/produk/index.blade.php` | `produk` | Product Engineering | `POST /produk [produk.store]` |
| 55 | `master/satuan/index.blade.php` | `?` | ? | — |
| 56 | `master/setting_harga/index.blade.php` | `?` | ? | `POST /setting-harga/{id_produk}/tier [setting-harga.tier.store]`<br>`PATCH /setting-harga-tier/{id} [setting-harga.tier.update]` |
| 57 | `master/supplier/index.blade.php` | `tambah-supplier` | Input Pemasok Baru | `POST /supplier [supplier.store]` |
| 58 | `master/supplier/index.blade.php` | `edit-supplier` | Perbarui Data Pemasok | — |
| 59 | `master/user/index.blade.php` | `user-tambah` | Tambah Pengguna | `POST /users/store [users.store]` |
| 60 | `master/user/index.blade.php` | `user-edit` | Edit Pengguna | — |
| 61 | `partials/modal-pelunasan-hutang.blade.php` | `pelunasan-hutang` | Pelunasan Hutang Pemasok | — |
| 62 | `partials/supplier-baru-modal.blade.php` | `supplier-baru` | Input Pemasok Baru | — |
| 63 | `pembelian-bahan/create.blade.php` | `sj-picker` | Pilih Surat Jalan | — |
| 64 | `penjualan-barang/create.blade.php` | `konsumen-baru` | Daftar Konsumen Baru | — |
| 65 | `penjualan/create.blade.php` | `konsumen-baru` | Daftar Konsumen Baru | — |
| 66 | `penjualan/edit-approval.blade.php` | `tolak-edit` | Tolak Permintaan Edit | — |
| 67 | `produksi/index.blade.php` | `modalBahanAktual` | Bahan Aktual Produksi | — |
| 68 | `produksi/index.blade.php` | `modalPemakaianBersama` | Catat Pemakaian Bersama | `POST /produksi/pemakaian-bersama [produksi.pemakaian-bersama]` |

Modal manual/dialog kustom (bukan `<x-modal>`, terdeteksi dari id/role dialog): lihat kolom "Modal terdeteksi" pada tabel §5.2 (contoh: `modal-preview-berkas-form`, `version-history-modal`, `media-modal`, `modal-pasangan`, `modal-quick-picker`, `skPanel`, `skChat`, `premium-mega`). Semua modal ini akan diaudit pada Fase 2 untuk otorisasi endpoint, validasi, data sensitif di hidden input/data-*, dan pencegahan submit ganda.

### 5.4 Component dan partial (dipakai lintas halaman)

| Jenis | File |
|---|---|
| Component | `resources/views/components/badge.blade.php` |
| Component | `resources/views/components/button.blade.php` |
| Component | `resources/views/components/card.blade.php` |
| Component | `resources/views/components/empty-state.blade.php` |
| Component | `resources/views/components/form/group.blade.php` |
| Component | `resources/views/components/form/input.blade.php` |
| Component | `resources/views/components/form/select.blade.php` |
| Component | `resources/views/components/hint.blade.php` |
| Component | `resources/views/components/laporan/print-table.blade.php` |
| Component | `resources/views/components/laporan/resume-table.blade.php` |
| Component | `resources/views/components/modal.blade.php` |
| Component | `resources/views/components/page-header.blade.php` |
| Component | `resources/views/components/polling-notifikasi.blade.php` |
| Component | `resources/views/components/table.blade.php` |
| Component | `resources/views/components/table/pagination.blade.php` |
| Component | `resources/views/components/thumb-berkas.blade.php` |
| Partial | `resources/views/akses/_matriks.blade.php` |
| Partial | `resources/views/akuntansi/_subnav.blade.php` |
| Partial | `resources/views/analisis/partials/delta-badge.blade.php` |
| Partial | `resources/views/jersey/master/_filter-toolbar.blade.php` |
| Partial | `resources/views/jersey/master/_row-harga.blade.php` |
| Partial | `resources/views/jersey/master/_row-simple.blade.php` |
| Partial | `resources/views/jersey/master/_row-size.blade.php` |
| Partial | `resources/views/jersey/orders/_csv-pemain-card-buttons.blade.php` |
| Partial | `resources/views/jersey/orders/_csv-pemain-hasil-panel.blade.php` |
| Partial | `resources/views/jersey/orders/_csv-pemain-tools.blade.php` |
| Partial | `resources/views/jersey/orders/_line-card-fields.blade.php` |
| Partial | `resources/views/jersey/orders/_player-row-fields.blade.php` |
| Partial | `resources/views/jersey/orders/_size-helper.blade.php` |
| Partial | `resources/views/jersey/orders/_spk-sheet.blade.php` |
| Partial | `resources/views/jersey/orders/_urut-ekspor-pemain.blade.php` |
| Partial | `resources/views/layouts/_app-footer.blade.php` |
| Partial | `resources/views/layouts/_chat-sticky.blade.php` |
| Partial | `resources/views/layouts/_premium-bar.blade.php` |
| Partial | `resources/views/master/konsumen/_field.blade.php` |
| Partial | `resources/views/partials/command-palette.blade.php` |
| Partial | `resources/views/partials/dashboard-info-terbaru.blade.php` |
| Partial | `resources/views/partials/dashboard-tab.blade.php` |
| Partial | `resources/views/partials/divisi-tabs.blade.php` |
| Partial | `resources/views/partials/image-compress-script.blade.php` |
| Partial | `resources/views/partials/modal-pelunasan-hutang.blade.php` |
| Partial | `resources/views/partials/nama-barang-jersey-script.blade.php` |
| Partial | `resources/views/partials/print-header.blade.php` |
| Partial | `resources/views/partials/print-report-footer.blade.php` |
| Partial | `resources/views/partials/print-report-header.blade.php` |
| Partial | `resources/views/partials/print-report-table.blade.php` |
| Partial | `resources/views/partials/print-style.blade.php` |
| Partial | `resources/views/partials/quick-picker.blade.php` |
| Partial | `resources/views/partials/rupiah-format-script.blade.php` |
| Partial | `resources/views/partials/spk-print-style.blade.php` |
| Partial | `resources/views/partials/spk-print-toolbar.blade.php` |
| Partial | `resources/views/partials/supplier-baru-modal.blade.php` |
| Partial | `resources/views/partials/tooltip-script.blade.php` |
| Partial | `resources/views/pengaturan/partials/footer-render.blade.php` |
| Partial | `resources/views/pengaturan/partials/renderer-styles.blade.php` |
| Partial | `resources/views/pengaturan/partials/scroll-reveal.blade.php` |
| Partial | `resources/views/pengaturan/partials/section-render.blade.php` |
| Partial | `resources/views/pengaturan/partials/smooth-scroll.blade.php` |
| Partial | `resources/views/postingan/_daftar.blade.php` |
| Partial | `resources/views/publik/_kartu.blade.php` |
| Partial | `resources/views/publik/partials/theme-vars.blade.php` |
| Partial | `resources/views/spk/_qr-script.blade.php` |
| Partial | `resources/views/spk/_spk-sheet.blade.php` |

## 6. Catatan untuk Fase 2 (belum diaudit)

- Semua temuan kerentanan belum diverifikasi; Fase 1 hanya inventarisasi.
- Pemeriksaan kode keamanan (otorisasi per aksi, IDOR, validasi, XSS Blade, CSRF, upload, kebocoran data, secret, dependency audit) dilakukan di Fase 2.
- Sebelum menjalankan tes di Fase 2/3 wajib: `php artisan config:clear`, membuat `.env.testing` dengan database terpisah, dan membuktikan koneksi test bukan database utama; `RefreshDatabase` akan menghapus isi database.
- Status `APP_ENV`, `APP_DEBUG`, `APP_KEY`, nilai `orion_api.*`, dan isi `role_permissions` **BELUM DIVERIFIKASI** karena `.env`/database operasional tidak boleh disentuh.
- Daftar route diambil dari source; tidak ada route dinamis di luar yang terdaftar pada `route:list` saat ini.
