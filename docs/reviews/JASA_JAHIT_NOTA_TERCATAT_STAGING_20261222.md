# Jasa Jahit Borongan — Nota Sudah Dicatat Dinonaktifkan di Dropdown (Uji Staging)

Tanggal: 22 Desember 2026
Status: **STAGING ONLY — belum diterapkan ke V2, belum di-commit ke branch fitur, belum di-push.**

## Perilaku baru

1. Form **Catat Jahit Nota** (`resources/views/jasa-jahit/index.blade.php`):
   - Nota yang sudah punya catatan jahit tetap tampil di dropdown tetapi `disabled` (abu-abu) dengan label `— sudah dicatat` atau `— sudah dibayar`.
   - Nota yang belum dicatat diurutkan lebih dulu, lalu nota yang sudah dicatat.
   - Kartu **Nota Menunggu Jahit** kini hanya menghitung nota yang belum punya catatan jahit.
2. Server (`JasaJahitController::storeCatat`) menolak kiriman ulang untuk `id_transaksi_detail` yang sudah tercatat, dalam transaksi dengan `lockForUpdate` pada baris nota:
   - Sudah dicatat & belum dibayar: minta hapus catatan lama dulu.
   - Sudah dicatat & sudah dibayar: sebut nomor KK, koreksi lewat pembatalan Kas Kecil.
   - Opsi "Tanpa nota (biaya jahit lain)" tetap bisa dicatat berulang.

## Validasi staging

- PHPUnit: `tests/Feature/JasaJahitNotaTercatatTest.php`, `tests/Feature/JasaJahitPenjahitTest.php`, `tests/Feature/UpahJahitKasKecilTest.php` → **15 tes, 91 assertion, OK**.
- `php -l` controller & test: OK.
- `git diff --check`: OK.
- DB uji: `percetakan_erp_v2maint_testing` @ 127.0.0.1:3307 (MariaDB sintetis, sudah dimatikan setelah uji).
- Uji browser visual: NOT TESTED.
