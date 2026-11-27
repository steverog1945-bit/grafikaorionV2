# Chat Tim & Sticky Note — port V2

## Ringkasan

Port fitur chat tim dan catatan/pengingat dari erpV3 ke V2 dengan perbaikan pada dua
laporan terbaru:

1. **Chat tim server error** — penyebabnya tabel `chat_pesan`/`chat_baca` belum ada
   pada instalasi yang dipakai browser. Kini endpoint memeriksa keberadaan tabel
   dan kolom lebih dulu, lalu mengembalikan `503` dengan pesan yang jelas rather
   bukan `QueryException` 500.
2. **Pengingat sticky muncul di sisi kiri** — aturan global `aside { left: 0;
   z-index: 50; ... !important }` di `layouts/app.blade.php` menimpa panel
   catatan. Kini `aside.sk-panel` dikunci ke kanan dengan selector yang lebih
   spesifik, termasuk light/dark dan mode sidebar terang.

Status implementasi: **PASS untuk kode dan regresi otomatis**. Migrasi belum dijalankan
pada database lokal oleh agen; chat akan tetap balas `503` sampai migrasi dijalankan
di lingkungan isolasi oleh operator.

## Perubahan utama

- `app/Models/ChatPesan.php`, `ChatBaca.php`, `StickyNote.php` — model baru.
- `app/Http/Controllers/ChatController.php` — endpoint pesan, tujuan, baca, kirim;
  sanitasi teks, filter role, GD guard, dan guard skema baru.
- `app/Http/Controllers/StickyNoteController.php` — CRUD catatan pribadi, pencarian
  konsumen/pesanan, WA selesai, `DB` facade di-import, dan guard skema baru.
- `database/migrations/2026_11_27_130000_create_chat_tim_tables.php` — tabel chat;
  perbaikan penting: `->after(...)` tidak dipakai di dalam `Schema::create()`.
- `database/migrations/2026_11_27_130100_create_sticky_note_table.php` — tabel
  sticky note; perbaikan `->after(...)` yang sama.
- `routes/web.php` — route auth-only di luar `menu.access` supaya tidak fail-closed.
- `resources/css/chat-sticky.css` — komponen prefixed `sk-`, token tema existing,
  safe-area, dark mode, dan override posisi panel kanan.
- `resources/css/app.css` — import stylesheet komponen.
- `resources/views/layouts/_chat-sticky.blade.php` — rail/FAB, panel, chat, sticky
  float, polling ringan, dan render aman dengan `textContent`.
- `resources/views/layouts/app.blade.php` — include partial setelah shell utama.
- `tests/Feature/ChatStickyNoteV2Test.php` — 21 test regresi.
- `tests/Feature/MatriksRuteKeamananTest.php` — daftar route auth-only baru.

## Validasi

- `git diff --check`: **PASS**.
- `php -l` untuk controller dan test yang diubah: **PASS**.
- `php vendor\bin\phpunit --filter ChatStickyNoteV2Test` (DB_PORT=3307):
  **PASS** — 21 test, 96 assertion.
- `php -d extension=gd vendor\bin\phpunit --filter ChatStickyNoteV2Test`:
  **PASS** — 21 test, 100 assertion; `LASTEXITCODE=0` (jalur GD aktif ikut terverifikasi).
- `php vendor\bin\phpunit --filter 'MatriksRuteKeamananTest|TestDatabaseIsolationGuardTest|ChatStickyNoteV2Test'`:
  **PASS** — 29 test, 112 assertion.
- Suite Feature+Unit penuh (`DB_PORT=3307`): **PASS** — 1658 test, 7410 assertion,
  15 skipped. PHPUnit menulis `OK, but there were issues!` karena 231 deprecation;
  `exit 1` pada pipeline PowerShell berasal dari stderr bawaan yang sudah ada
  (`Brand theme settings ...` dan `The system cannot find the path specified.`),
  bukan kegagalan test.
- `php artisan view:cache`: **PASS**.
- `npm run build`: **PASS** — Vite 7.3.8, CSS hash `app-CqdMxYeZ.css`.

### Verifikasi visual

- **STATIC PREVIEW / BROWSER DOM CHECK**, bukan screenshot ERP terautentikasi.
- Setelah build baru dimuat ulang tanpa cache, `<aside id="skPanel">` terukur:
  `position: fixed; right: 0; left: 610px; width: 390px; z-index: 45`,
  latar `rgb(255,255,255)`, `border-right: 0`, `border-left: 1px`.
- Mode dark: latar `rgb(31,50,59)`, teks `rgb(247,250,251)`, tetap `right: 0`.
- Screenshot ERP nyata: **TIDAK ADA** (tidak ada sesi login sah dan migrasi tidak
  dijalankan oleh agen).

## Risiko dan batas

- Database lokal yang dipakai browser belum memiliki tabel baru. Endpoint kini
  gagal terkontrol (`503`) dan tidak lagi menimpa log dengan 500.
- Migrasi tidak dijalankan agen karena batas keselamatan workspace. Operator
  perlu menjalankan dua migrasi di lingkungan isolasi sebelum fitur aktif penuh.
- Notifikasi browser memakai polling 6 detik, bukan WebSocket; tidak ada perubahan
  pada business logic, RBAC, model lama, atau konfigurasi produksi.
- Produksi `C:\xampp\htdocs\grafikaorion`, `.env`, `oriondb`, kredensial, dan backup
  tidak disentuh. Merge/deploy tidak dilakukan.
