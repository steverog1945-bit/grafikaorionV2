# Jasa Jahit Borongan — Nota Sudah Dicatat Dinonaktifkan di Dropdown (Uji Staging)

Tanggal: 22 Desember 2026
Status: **SUDAH DITERAPKAN ke V2** — commit `9390b798` (fast-forward `54f391d9` → `9390b798`) di branch `feat/fls280-finishing-v2`; laporan promosi & investigasi 419: `docs/reviews/JASA_JAHIT_PROMOSI_V2_DAN_419_20261222.md`.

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
