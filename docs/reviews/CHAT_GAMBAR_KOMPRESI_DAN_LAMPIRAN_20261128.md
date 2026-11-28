# Kompresi gambar chat dan lampiran bergambar — 28 November 2026

Branch: `feature/chat-sticky-v2`
Lingkungan: klon kerja `C:\xampp\htdocs\grafikaorionV2`, database uji terisolasi `percetakan_erp_testing` port 3307.
Produksi, `.env`, `oriondb`, sertifikat, dan backup tidak disentuh.

## 1. Masalah

- Pesan "Lampiran gambar tidak aktif di server ini" muncul karena ekstensi GD pada PHP lokal XAMPP masih berkomentar (`;extension=gd`).
- Gambar chat hasil unggah belum dibatasi ukuran akhirnya, sehingga bisa besar.
- Tombol lampiran dokumen hanya menerima PDF/DOCX/XLSX/PPTX/TXT; gambar belum masuk daftar lampiran berkas.

## 2. Perubahan lingkungan lokal (di luar repo)

- `C:\xampp\php\php.ini`: `;extension=gd` → `extension=gd`.
- Service `Apache2.4` di-restart.
- Verifikasi web SAPI: `http://localhost/grafikaorionV2/public/__gdcheck.php` (file sementara, sudah dihapus) menjawab `GD_AKTIF`.

Perubahan ini tidak ikut ter-commit dan tidak menyentuh produksi.

## 3. Perubahan kode

| Berkas | Perubahan |
|---|---|
| `app/Http/Controllers/ChatController.php` | `simpanGambar()` kini memanggil `kompresJpeg()`: lebar maks. 1280 px, quality JPEG diturunkan bertahap `82 → 42`, lalu dimensi dikecilkan 18% per putaran (maks. 8 putaran) sampai hasil ≤ 100 KB (`MAKS_BYTE_GAMBAR = 102400`). Tetap memakai `getimagesize`, batas dimensi 6000 px dan 12 juta piksel, serta latar putih untuk PNG transparan. Docblock diperbarui. |
| `app\Support\ChatBerkas.php` | Daftar putih lampiran ditambah `jpg`, `jpeg`, `png`, `webp`. Gambar divalidasi dengan `getimagesize` (jenis harus sesuai ekstensi, dimensi/piksel dibatasi), lalu disimpan privat dan diunduh lewat endpoint yang sama dengan dokumen. MIME `image/jpeg`, `image/png`, `image/webp`. |
| `resources/views/layouts/_chat-sticky.blade.php` | `accept` pada `#skChatBerkas` ditambah `.jpg,.jpeg,.png,.webp` dan MIME gambar; judul/aria-label serta pesan validasi JS menyebut JPG/PNG/WebP. `BERKAS_SAH` juga menerima gambar. |
| `tests/Feature/ChatBerkasTest.php` | Assert daftar format diperbarui; tes baru: gambar sah menjadi lampiran privat dan gambar palsu ditolak. |
| `tests/Feature/ChatTempelGambarDanSuaraTest.php` | Tes baru: gambar berderau 900×900 dikompresi menjadi ≤ 100 KB. |

Aturan lama tetap berlaku: satu pesan hanya boleh satu lampiran (gambar inline **atau** berkas), berkas privat tidak bisa diakses langsung, dan unduhan memakai `Content-Disposition: attachment` + `nosniff`.

## 4. Validasi

| Pemeriksaan | Hasil |
|---|---|
| `php -m` | `gd` tampil |
| Permintaan HTTP ke skrip pengecekan sementara | `GD_AKTIF` |
| `phpunit --filter='ChatBerkasTest\|ChatTempelGambarDanSuaraTest\|ChatStickyNoteV2Test'` | PASS — 45 tes, 223 asersi |
| `phpunit --filter=test_gambar_dikompresi_maksimal_seratus_kb --testdox` | PASS — benar-benar dijalankan (bukan skip), ukuran berkas hasil ≤ 102400 byte |
| `php artisan view:cache` | PASS |
| `git diff --check` | PASS |

Catatan: gambar sangat sederhana bisa di bawah 70 KB; target yang dijamin adalah **maksimal 100 KB**, bukan memaksa membengkak sampai 70 KB.

## 5. Keterbatasan dan status NOT TESTED

- **Screenshot UI ERP nyata: TIDAK ADA.** Validasi berupa tes fitur dan pengecekan HTTP lokal, bukan klaim visual.
- Kompresi memakai JPEG, sehingga transparansi PNG/WEBP berubah menjadi latar putih (sudah perilaku lama).
- Belum diuji manual di browser untuk lampiran gambar berukuran maks. 10 MB; batas dan validasi sudah diuji lewat tes fitur.
- Aktivasi GD lokal harus diulang jika PHP/XAMPP diinstal ulang; tidak otomatis ikut deploy.

## 6. Status

Implementasi selesai dan tervalidasi pada tingkat kode + tes otomatis.
Produksi tidak disentuh. Merge dan deploy tidak dilakukan.
