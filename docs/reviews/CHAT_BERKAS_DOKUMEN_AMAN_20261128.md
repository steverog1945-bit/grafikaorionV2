# Lampiran Dokumen Aman pada Chat Tim — 28 November 2026

Branch: `feature/chat-sticky-v2`
Lingkungan: klon kerja `C:\xampp\htdocs\grafikaorionV2`, database uji terisolasi `percetakan_erp_testing` port 3307.
Produksi, `.env`, `oriondb`, sertifikat, dan backup tidak disentuh.

## 1. Latar dan batasan

Chat tim sebelumnya hanya menerima gambar: unggahan di-dekode ulang dengan GD lalu
disimpan sebagai JPEG di disk publik. Permintaan baru adalah mengirim **dokumen**
(PDF, DOCX, XLSX, PPTX, TXT) tanpa membuka celah eksekusi berkas.

Karena itu jalur dokumen dibuat terpisah dari jalur gambar:

- Gambar tetap memakai re-encode GD dan disk `public` seperti sebelumnya.
- Dokumen tidak pernah disimpan apa adanya di webroot, tidak pernah dieksekusi,
  dan hanya disajikan sebagai unduhan lewat endpoint ber-otorisasi.
- Satu pesan hanya boleh membawa satu jenis lampiran: gambar **atau** dokumen.

## 2. Aturan keamanan yang diterapkan

| Lapisan | Aturan |
|---|---|
| Ekstensi | Daftar putih: `pdf`, `docx`, `xlsx`, `pptx`, `txt`. Ekstensi lain ditolak sebelum berkas disimpan. |
| Ukuran | 1 byte s.d. 10 MB (`ChatBerkas::MAKS_KB = 10240`). |
| Isi PDF | Wajib diawali `%PDF-`; ditolak bila mengandung kunci aksi aktif `/JavaScript`, `/JS`, `/Launch`, `/EmbeddedFile`, `/RichMedia`, `/SubmitForm`, `/ImportData`, `/GoToE`, atau `/AA`. |
| Isi Office | Wajib ZIP (`PK\x03\x04`), wajib punya `[Content_Types].xml` dan bagian utama sesuai jenis (`word/document.xml`, `xl/workbook.xml`, `ppt/presentation.xml`), dan ditolak bila ada `vbaProject.bin` (makro). |
| TXT | Wajib UTF-8 dan tidak boleh mengandung byte NUL. |
| Penyimpanan | Disk `local` (`storage/app/private`), nama acak 40 karakter + ekstensi dari daftar putih, bukan nama kiriman pengguna. Bukan di `public/`, jadi tidak bisa diakses langsung lewat URL. |
| Metadata | `berkas` (path), `berkas_nama` (nama tampil bersih), `berkas_mime`, `berkas_ukuran`, `berkas_hash` (SHA-256). |
| Penyajian | `GET /chat/berkas/{id}`: wajib login, memakai aturan visibilitas pesan yang sama (`batasiUntukUser`), `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, `X-Download-Options: noopen`, `X-Frame-Options: DENY`, `Content-Security-Policy: default-src 'none'; sandbox`, `Cache-Control: private, no-store`. |
| Penghapusan | Menghapus pesan ikut menghapus berkas privat; kegagalan hapus berkas tidak membatalkan hapus pesan. |
| Instalasi lama | Bila kolom migrasi belum ada, unggah dokumen menjawab 503 dengan pesan jelas, sedangkan pesan teks tetap bisa dikirim (payload insert tidak menyertakan kolom berkas). |

Berkas tidak pernah dijalankan: pemeriksaan hanya membaca byte dan membuka ZIP
sebagai arsip (tanpa mengekstrak), lalu berkas disajikan sebagai attachment.

## 3. Perubahan berkas

| Berkas | Perubahan |
|---|---|
| `app/Support/ChatBerkas.php` | Baru. Daftar putih, pemeriksaan isi PDF/OOXML/TXT, penyimpanan privat, nama tampil aman, pemetaan MIME. |
| `database/migrations/2026_11_28_090000_add_berkas_to_chat_pesan.php` | Baru. Menambah 5 kolom nullable dengan penjaga `hasTable`/`hasColumn`; `down()` menghapusnya dengan penjaga. |
| `app/Models/ChatPesan.php` | Kolom berkas masuk `$fillable`. |
| `app/Http/Controllers/ChatController.php` | Validasi `berkas`, tolak gambar+dokumen sekaligus, simpan/hapus berkas, endpoint `unduhBerkas`, bentuk JSON `berkas`, penjaga `bisaBerkas()`, payload insert kondisional. |
| `routes/web.php` | `GET /chat/berkas/{id}` di grup `auth` + `throttle:polling`. |
| `resources/views/layouts/_chat-sticky.blade.php` | Tombol lampiran dokumen (selalu tampil di komposer), pratinjau nama+ukuran, kirim `FormData` berkas, tautan unduh di gelembung, teks notifikasi "Mengirim file". |
| `resources/css/chat-sticky.css` | Gaya chip pratinjau dan tautan berkas di gelembung. |
| `tests/Feature/ChatBerkasTest.php` | Baru. 11 skenario keamanan/izin/kompatibilitas. |
| `tests/Feature/ChatStickyNoteV2Test.php` | Pesan kosong kini menyebut "lampirkan berkas" (gambar bukan satu-satunya lampiran). |
| `tests/Feature/MatriksRuteKeamananTest.php` | Rute `GET /chat/berkas/{id}` masuk daftar rute di luar `menu.access` yang sudah dikenal. |

Tidak ada perubahan pada jalur gambar, nota kasir, SPK, Jersey, cetak A4/continuous,
business logic transaksi, stok, jurnal, RBAC, atau service worker.

## 4. Hasil validasi

| Pemeriksaan | Hasil |
|---|---|
| `php -l` pada `ChatController.php`, `ChatBerkas.php`, `ChatPesan.php`, migrasi, dan `ChatBerkasTest.php` | PASS |
| `php artisan view:cache` | PASS |
| `npm run build` (Vite 7.3.8, 484 modul) | PASS |
| `phpunit --filter='ChatBerkasTest\|ChatStickyNoteV2Test\|MatriksRuteKeamananTest'` | PASS — 44 tes, 204 asersi |
| `git diff --check` | PASS — tidak ada whitespace rusak |
| Suite penuh `phpunit --no-coverage` (DB uji port 3307) | PASS — 1679 tes, 7529 asersi, 15 *skipped* (sudah ada sebelumnya), 231 *deprecations* |

Catatan: 231 *PHPUnit Deprecations* berasal dari konfigurasi/tes lama, bukan kegagalan.
PowerShell menandai baris stderr (`Brand theme settings file ...`, `The system cannot find the path specified.`)
sebagai *NativeCommandError*; keluaran PHPUnit sendiri berakhir `OK`. Tidak ada tes gagal.

### Perbaikan ikon lampiran (tindak lanjut)

Ikon lampiran dokumen awalnya dibungkus `@if($skBisaBerkas)` yang memeriksa
keberadaan kolom migrasi lewat `Schema::hasColumns`. Pada instalasi yang belum
migrasi, ikon tidak tampil sama sekali. Gate ini dihapus: ikon dan pratinjau
sekarang selalu dirender di komposer, sehingga pengguna bisa memilih berkas.
Controller tetap menjaga kompatibilitas: bila kolom belum ada, unggah dokumen
mendapat 503 dengan pesan jelas, sementara pesan teks tetap terkirim. Ikon juga
diubah ke simbol dokumen dengan tanda `+` agar mudah dibedakan dari ikon gambar.

**Insiden view cache (28 November 2026, 11.02):** setelah variabel dihapus,
permintaan yang masih memakai Blade terkompilasi lama menimbulkan
`Undefined variable $skBisaBerkas`. Kompilasi ulang
(`php artisan view:clear && php artisan view:cache`) menghilangkan referensi
tersebut. Sebagai pengaman saat deploy, variabel `$skBisaBerkas = true`
didefinisikan kembali di komposer supaya view cache lama pun tidak error; nilai
true membuat ikon tetap tampil. Log aplikasi tidak mencatat error ini lagi
setelah perbaikan.

### Skenario yang diuji

1. PDF sah tersimpan di disk privat (bukan `public`), nama file acak, dan diunduh sebagai attachment dengan `nosniff`.
2. `.exe`, `.php`, `.html`, `.svg`, PDF palsu, dan DOCX palsu ditolak; tidak ada baris pesan maupun berkas tersimpan.
3. PDF berisi `/JavaScript` ditolak.
4. DOCX bermakro (`vbaProject.bin`) ditolak; DOCX sah diterima.
5. TXT UTF-8 diterima; TXT ber-byte NUL ditolak.
6. Pengguna lain tidak bisa mengunduh berkas DM; pengirim dan penerima bisa.
7. Menghapus pesan menghapus berkas privat.
8. Gambar + dokumen dalam satu pesan ditolak 422.
9. Tamu diarahkan ke login saat membuka endpoint unduhan.
10. Instalasi tanpa kolom berkas tetap bisa mengirim pesan teks dan tidak menghasilkan 500.

## 5. Keterbatasan dan status NOT TESTED

- **Pemeriksaan PDF bersifat heuristik.** Kunci aksi di objek terkompresi (object stream) tidak diurai. Pertahanan utama tetap: berkas tidak pernah dieksekusi, disimpan di luar webroot, dan selalu dikirim sebagai attachment dengan `nosniff` + CSP sandbox.
- **GD tidak aktif di lingkungan ini**, sehingga jalur unggah gambar tidak dijalankan ulang. Perubahan tidak menyentuh jalur tersebut.
- **Screenshot UI ERP nyata: TIDAK ADA.** Menjalankan aplikasi penuh di luar harness uji akan menyentuh database/rahasia, yang dilarang pada sesi ini. Validasi UI dilakukan lewat render Blade nyata di tes fitur (`/dashboard` memuat `skChatBerkas`, pratinjau, dan `FormData`), bukan klaim visual.
- **Migrasi tidak dijalankan di staging/produksi.** Migrasi hanya dieksekusi otomatis oleh `RefreshDatabase` pada database uji terisolasi port 3307.
- **Pint tidak dijadikan gerbang.** Baseline repo memang belum bersih menurut konfigurasi Pint (file lama ikut ditandai), sehingga pemformatan mengikuti gaya sekitar, bukan menulis ulang file lama.

## 6. Status

Implementasi selesai dan tervalidasi pada tingkat kode + tes otomatis.
Produksi tidak disentuh. Merge dan deploy tidak dilakukan.
