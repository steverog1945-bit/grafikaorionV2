# Chat Tim & Sticky Note: port V2

## Ringkasan

Port fitur chat tim dan catatan/pengingat dari erpV3 ke V2, lalu dilanjutkan sesuai
permintaan pengguna:

1. **Chat tim server error**: tabel `chat_pesan`/`chat_baca` belum ada pada instalasi
   yang dipakai browser. Controller memeriksa tabel dan kolom lebih dulu, lalu
   mengembalikan `503` dengan pesan jelas, bukan `QueryException` 500.
2. **Pengingat sticky muncul di sisi kiri**: aturan global `aside { left: 0; ... !important }`
   menimpa panel catatan. Kini `aside.sk-panel` dikunci ke kanan, termasuk light/dark
   dan mode sidebar terang.
3. **Area ketik chat terlalu kecil**: komposer dua baris: meta (tujuan + lampiran)
   dan isi (textarea auto-grow + kirim). Target sentuh minimum 44px di mobile.
4. **Bentuk sticky terlalu "kartu AI"**: tiket cetak: nomor urut, garis atas warna
   catatan, garis putus bawah, tanpa radius/shadow/stripe.
5. **Sticky Dynamic Island**: atas tengah topbar, ringkas saat tidak dipakai, ketuk
   untuk membuka, Escape untuk menutup. Dipakai di mobile **dan** desktop sesuai
   keputusan pengguna; ini pengecualian eksplisit dari aturan zero-diff desktop.
6. **Notifikasi produksi selesai**: satu entri `produksi-selesai` ditambahkan ke
   `NotifikasiService`, lalu mengalir ke `/sinyal` dan lonceng yang sudah ada.
   Tidak ada endpoint, tabel, route, atau controller notifikasi baru.
7. **Edit/hapus chat**: penulis mengubah pesannya sendiri; penulis atau Administrator
   menghapus. Tidak ada kolom `edited_at`/`deleted_at` baru; hapus bersifat permanen.
8. **Akun nonaktif dan avatar**: daftar tujuan dan validasi penerima hanya akun
   aktif; foto profil disajikan lewat endpoint chat scoped, dengan fallback inisial.
   Pesan lama tetap dibaca sebagai riwayat.
9. **Badge sidebar**: hanya SPK, Produksi, dan Monitoring Kasir. Panel lonceng dan
   total tetap menampilkan semua notifikasi.

Status: **perbaikan diterapkan dan terverifikasi pada kode, regresi otomatis, serta
runtime browser ERP V2 lokal**. Belum dinyatakan rampung untuk staging/produksi.
Dua migrasi dijalankan hanya pada database lokal V2 yang dipakai browser
(`grafikaorionv2`, `127.0.0.1:3306`), bukan `oriondb` dan bukan produksi.

## Perubahan utama

- `app/Models/ChatPesan.php`, `ChatBaca.php`, `StickyNote.php`: model baru.
- `app/Http/Controllers/ChatController.php`: endpoint pesan, tujuan, baca, kirim,
  ubah, hapus, dan avatar; sanitasi teks, filter role/akun aktif, GD guard, guard
  skema, dan visibilitas penulis.
- `app/Http/Controllers/StickyNoteController.php`: CRUD catatan pribadi, pencarian
  konsumen/pesanan, WA selesai, `DB` facade di-import, dan guard skema baru.
- `database/migrations/2026_11_27_130000_create_chat_tim_tables.php`: tabel chat.
- `database/migrations/2026_11_27_130100_create_sticky_note_table.php`: tabel sticky.
- `routes/web.php`: `PATCH /chat/pesan/{id}`, `DELETE /chat/pesan/{id}`, dan
  `GET /chat/avatar/{id_user}`. Semua tetap auth-only di luar `menu.access`.
- `resources/css/chat-sticky.css`: komponen prefixed `sk-`, token tema existing,
  safe-area, dark mode, komposer auto-grow, aksi chat, dan island sticky. `!important`
  dipakai pada radius pill karena aturan global `button` memaksa `var(--radius-md)`.
- `resources/css/app.css`: import stylesheet komponen.
- `resources/views/layouts/_chat-sticky.blade.php`: rail/FAB, panel, chat, island,
  polling ringan, render aman dengan `textContent`, editor inline, fallback avatar,
  dan Escape untuk menutup island.
- `app/Services/NotifikasiService.php`: entri `produksi-selesai` (`status_spk =
  Selesai`, `updated_at` 24 jam, nota tidak dibatalkan, route `produksi.index`).
- `resources/views/layouts/app.blade.php`: include partial; `renderNotif()` kini
  menormalisasi base URL aplikasi sebelum memfilter badge sidebar.
- `tests/Feature/ChatStickyNoteV2Test.php`, `NotifikasiTest.php`,
  `MatriksRuteKeamananTest.php`: regresi untuk seluruh perubahan di atas.

## Validasi otomatis

- `git diff --check`: **PASS**.
- `php -l` untuk controller dan test yang diubah: **PASS**.
- `php artisan test --filter='ChatStickyNoteV2Test|NotifikasiTest|MatriksRuteKeamananTest'`
  (DB_PORT=3307): **PASS**: 43 test, 181 assertion.
- `php artisan view:cache`: **PASS**.
- `npm run build`: **PASS**: Vite 7.3.8, CSS hash `app-BVAfdPde.css`
  (sebelumnya `app-VNHA32vs.css`).
- Suite penuh terbaru (DB_PORT=3307): **PASS**: 1652 test, 7466 assertion,
  15 skipped. Putaran sebelumnya: 1651 test, 7461 assertion, 15 skipped.

## Verifikasi runtime (ERP V2 lokal, sesi terautentikasi)

- Migrasi chat dan sticky terpasang (`[109] Ran`, `[110] Ran`) pada db lokal V2.
- Lonceng dashboard menampilkan entri **"36 Item produksi selesai (24 jam terakhir)"**
  dengan tautan `/produksi`; angka berubah mengikuti data ERP sungguhan.
- Badge sidebar: tepat tiga tautan berbadge: `/spk` **4**, `/produksi` **36**,
  `/kasir/monitoring` **74**. Panel lonceng tetap **10** entri, termasuk collecting,
  stok, PO, piutang, jersey, dan kelola kas. Ringkasan grup hanya menjumlahkan badge
  fokus (`Produksi & Logistik` 40, `Relasi Bisnis` 74).

### Sticky Dynamic Island

- Desktop (viewport aplikasi): pill `420×40` di `x=170, y=8`, `z-index 70` di atas
  topbar (`z-index 30`), radius `999px`, latar putih, `aria-expanded="false"`.
- Desktop setelah diketuk: isi `420×107` di `y=52`; kartu `border-top 3px solid
  rgb(11,122,95)`, `border-bottom 1px dashed rgb(189,213,220)`, `border-left 0`,
  radius `0`, `box-shadow none`, `::before content: counter(sk-tiket,
  decimal-leading-zero)`.
- Mobile (iframe asli 390×844): pill `366×44` di `x=8, y=8`; setelah diketuk isi
  `366×101` di `y=55`; radius tetap `999px`, `min-height 44px`.
- Escape menutup island; membuka panel catatan/chat tetap memakai tombol rail/FAB.
- Pemeriksaan geometri: pada lebar 768px, island berakhir di `y=48` sementara
  pusat tombol topbar ada di `y≈59`; pada 390px, burger dan menu mulai `y=51`.
  Titik klik kontrol navigasi tidak tertutup pill.
- Catatan yang dipin dibaca sebagai tiket kerja, bukan kartu bulat bermbayang.

### Chat

- Composer desktop: textarea `44px`/font `14px`; mobile: `52px`, select dan kirim
  `44px`; auto-grow maksimal `112px`.
- Avatar: pesan dengan foto profil memakai `GET /chat/avatar/{id_user}`. Pengujian
  browser: `200`, `image/jpeg`, `176450` byte, `<img naturalWidth=2048>`. UI chat
  tidak membuka URL `/storage/profil/*` langsung. Bila berkas hilang, inisial muncul.
- Pesan uji sintetis dibuat, diubah menjadi "UJI CHAT V2 27 Nov 2026 - SUDAH DIUBAH",
  lalu dihapus lewat tombol Hapus + konfirmasi. DOM kehilangan node pesan dan toast
  "Pesan dihapus." muncul. Data uji sudah bersih; pesan lama pengguna tidak diubah.
- Pesan yang ditargetkan ke akun/role lain tetap terlihat oleh penulisnya, supaya
  tombol Ubah/Hapus tidak hilang dari percakapan tersebut.
- Polling 6 detik memuat 50 pesan terakhir dan menyelaraskan perubahan isi serta
  penghapusan dari klien lain. Uji runtime: pesan uji id 8 muncul tanpa reload,
  teksnya berubah dari "A" menjadi "B" lewat `PATCH` API, lalu node-nya hilang
  setelah `DELETE` API. Tidak ada data uji yang tertinggal dan console error `[]`.
- Daftar tujuan hanya memuat akun aktif; subtitle panel kini "Anggota tim aktif".

### Screenshot ERP ASLI

Sesi `/grafikaorionV2/dashboard` yang sudah login, database lokal V2 yang sama
dengan browser. File PNG nyata, bukan fixture HTML dan bukan hasil generasi:

- `docs/reviews/assets/chat-sticky-v2-island-compact-desktop.png`: 87788 bytes.
- `docs/reviews/assets/chat-sticky-v2-island-open-desktop.png`: 96415 bytes.
- `docs/reviews/assets/chat-sticky-v2-island-compact-mobile.png`: 93121 bytes.
- `docs/reviews/assets/chat-sticky-v2-island-open-mobile.png`: 100018 bytes.
- `docs/reviews/assets/chat-sticky-v2-chat-avatar-actions.png`: 108151 bytes.
- `docs/reviews/assets/chat-sticky-v2-composer-ticket-mobile.png`: 71106 bytes,
  arsip sebelum sticky dipindah ke island.

![Island sticky ringkas di desktop](assets/chat-sticky-v2-island-compact-desktop.png)

![Island sticky terbuka di desktop](assets/chat-sticky-v2-island-open-desktop.png)

![Island sticky ringkas pada lebar 390px](assets/chat-sticky-v2-island-compact-mobile.png)

![Island sticky terbuka pada lebar 390px](assets/chat-sticky-v2-island-open-mobile.png)

![Chat dengan avatar dan tombol Ubah/Hapus](assets/chat-sticky-v2-chat-avatar-actions.png)

Catatan jujur: agen tidak dapat membaca piksel gambar di sesi ini. Klaim visual
didukung oleh metrik DOM di atas dan file PNG yang diverifikasi sebagai gambar valid;
pengguna dapat melihat file-file tersebut langsung.

## Risiko dan batas

- Endpoint tetap memiliki guard `503` untuk instalasi lain yang belum bermigrasi.
- Hapus chat bersifat permanen dan tidak menyimpan riwayat penghapusan. Tidak ada
  penghapusan harian otomatis; keputusan scheduler ditunda sampai ada instruksi.
- Endpoint avatar chat hanya melayani foto akun sendiri atau akun yang benar-benar
  berbagi percakapan yang boleh dilihat. Ia tidak membuka akses global ke
  `BerkasPrivatController`. Eksposur `public/storage` yang sudah ada tidak diubah
  dalam scope ini, jadi klaim ini hanya berlaku untuk endpoint chat.
- `produksi-selesai` sengaja identik dengan erpV3. **Risiko yang belum diperbaiki:**
  `ProduksiController::selesai()` menulis `status_spk` tanpa menetapkan `updated_at`,
  dan kolom `transaksi_detail.updated_at` tidak punya `ON UPDATE CURRENT_TIMESTAMP`.
  Jendela "24 jam terakhir" bisa undercount. Tidak diubah di sini karena itu
  business logic/skema.
- Entri `produksi-selesai` dan `collecting` dapat menghitung pekerjaan yang sama
  pada nota yang sudah siap diambil; perilaku ini memang ada di erpV3.
- Notifikasi browser memakai polling, bukan WebSocket; cache `/sinyal` dan
  `NotifikasiService` dapat menunda badge beberapa detik.
- **NOT TESTED:** staging/produksi, perangkat sentuh iOS sungguhan, dan uji multi-user
  lintas akun secara langsung (validasi akun nonaktif dan avatar scoped sudah diuji
  otomatis).
- Produksi `C:\xampp\htdocs\grafikaorion`, `.env`, `oriondb`, kredensial, dan backup
  tidak disentuh. Merge/deploy tidak dilakukan.
