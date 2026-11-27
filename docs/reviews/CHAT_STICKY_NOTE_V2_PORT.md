# Chat Tim & Sticky Note — port V2

## Ringkasan

Port fitur chat tim dan catatan/pengingat dari erpV3 ke V2, dengan dua perbaikan yang
diminta pengguna:

1. **Chat tim server error** — penyebabnya tabel `chat_pesan`/`chat_baca` belum ada
   pada instalasi yang dipakai browser. Controller kini memeriksa tabel dan kolom
   lebih dulu, lalu mengembalikan `503` dengan pesan jelas, bukan `QueryException` 500.
2. **Pengingat sticky muncul di sisi kiri** — aturan global
   `aside { left: 0; z-index: 50; ... !important }` di `layouts/app.blade.php`
   menimpa panel catatan. Kini `aside.sk-panel` dikunci ke kanan dengan selector
   yang lebih spesifik, termasuk light/dark dan mode sidebar terang.

Status: **PASS untuk kode, regresi otomatis, dan verifikasi runtime pada database
lokal V2**. Setelah pengguna meminta fitur benar-benar bisa dipakai, dua migrasi
baru dijalankan hanya pada database lokal V2 yang dipakai browser
(`grafikaorionv2`, `127.0.0.1:3306`), bukan `oriondb` dan bukan produksi.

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

## Validasi otomatis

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

## Verifikasi runtime (ERP V2 lokal, sesi terautentikasi)

- `php artisan migrate:status`: `2026_11_27_130000_create_chat_tim_tables`
  `[109] Ran` dan `2026_11_27_130100_create_sticky_note_table` `[110] Ran`.
- `GET /grafikaorionV2/public/chat/pesan` → **200**
  `{"pesan":[],"id_terakhir":0,"belum":0,"saya":1}`.
- `GET /grafikaorionV2/public/catatan` → **200**
  `{"catatan":[],"sekarang":"..."}`.
- `POST /chat/kirim` pesan uji → **201**, pesan tampil di daftar; `POST /catatan`
  catatan uji → **201**, catatan tampil di daftar. Keduanya lalu dihapus: sisa
  chat `0`, sisa catatan `0`.
- Tidak ada `production.ERROR` baru pada `storage/logs/laravel-2026-11-27.log`
  setelah verifikasi pukul 15:15.
- Panel setelah animasi selesai: `.sk-panel.sk-open`, `right: 0`, `transform: none`,
  lebar `390px`, `rect.left 1221.25`, `rect.right 1611.25`, `clientWidth 1611`,
  latar `rgb(255,255,255)`, `border-right: 0`.
- Sticky mengambang: `right: 16px`, `bottom: 96px`, `rect.right 1595.25` masih
  di dalam `clientWidth 1611`, teks catatan uji terlihat.

### Screenshot ERP ASLI

Sesi `/grafikaorionV2/public/dashboard` yang sudah login, db lokal V2 yang sama
dengan browser. File PNG nyata, bukan fixture HTML dan bukan hasil generasi:

- `docs/reviews/assets/chat-sticky-v2-sticky-right.png` — 1611×855, 111253 bytes.
  Menampilkan sticky pengingat di kanan bawah.
- `docs/reviews/assets/chat-sticky-v2-panel.png` — 390×855, 4245 bytes. Panel
  catatan terbuka dengan latar terang dan tepi kanan melekat.

![Sticky pengingat di kanan](assets/chat-sticky-v2-sticky-right.png)

![Panel catatan kanan](assets/chat-sticky-v2-panel.png)

Catatan jujur: agen tidak dapat membaca piksel gambar di sesi ini. Klaim visual
didukung oleh metrik DOM di atas dan file PNG yang diverifikasi berupa gambar
valid berdimensi tersebut; pengguna dapat melihat kedua file langsung.

## Risiko dan batas

- Dua migrasi kini sudah terpasang pada database lokal V2 yang dipakai browser.
  Keduanya punya `down()` dan tidak menghapus tabel lain. Produksi tidak disentuh.
- Endpoint tetap memiliki guard `503` untuk instalasi lain yang belum bermigrasi,
  sehingga tidak kembali menjadi 500.
- Notifikasi browser memakai polling 6 detik, bukan WebSocket; tidak ada perubahan
  pada business logic, RBAC, model lama, atau konfigurasi produksi.
- Produksi `C:\xampp\htdocs\grafikaorion`, `.env`, `oriondb`, kredensial, dan backup
  tidak disentuh. Merge/deploy tidak dilakukan.
