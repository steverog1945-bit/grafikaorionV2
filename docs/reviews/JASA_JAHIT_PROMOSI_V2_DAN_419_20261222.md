# Jasa Jahit di V2 & Investigasi 419 Tarif Jahit (22 Desember 2026)

Branch: `feat/fls280-finishing-v2` · Remote: `grafikaorionV2`

## 1. Promosi perubahan Jasa Jahit ke V2

- Owner menyetujui penerapan setelah uji staging PASS ("jika aman segera terapkan").
- Diterapkan sebagai **fast-forward** di `C:\xampp\htdocs\grafikaorionV2`: `54f391d9` → `9390b798` (tanpa commit baru, tanpa konflik, working tree bersih sebelum dan sesudah).
- Isi 4 file: `JasaJahitController.php`, `resources/views/jasa-jahit/index.blade.php`, `tests/Feature/JasaJahitNotaTercatatTest.php`, dan laporan staging `docs/reviews/JASA_JAHIT_NOTA_TERCATAT_STAGING_20261222.md`.
- Rincian perubahan dan hasil uji ada di laporan staging tersebut (PHPUnit staging: 15 tes / 91 assertion PASS).

## 2. Investigasi 419 saat menambah tarif jahit

### Gejala

- Apache access log, 22 Des 2026: `POST /grafikaorionV2/jasa-jahit` → **HTTP 419** dua kali (12:41:52 dan 12:41:56), referer `/jasa-jahit`, Chrome 159, dari 192.168.1.10.
- Respons 419 berukuran ~10 KB: halaman kustom `resources/views/errors/419.blade.php`, bukan halaman framework.

### Fakta yang diverifikasi

- **Sesi tidak berakhir.** Tepat setelah kejadian, `GET /masuk` (12:42:02) dijawab 302 ke `/dashboard` - pengguna masih login - lalu `/jasa-jahit` dimuat normal (12:42:35). Halaman 419 yang menyebut "sesi berakhir" menyesatkan.
- **Formulir tarif normal berhasil** di staging dengan middleware CSRF aktif: `POST /jasa-jahit` → 302 dan baris `jasa_jahit` tersimpan.
- Satu-satunya kode aplikasi yang meregenerasi token: login (`session()->regenerate()`), logout, dan `PastikanUserAktif` (akun dinonaktifkan tengah sesi). Pada Laravel 12 (`vendor/.../Session/Store.php:618`) `regenerate()` juga memanggil `regenerateToken()`, sehingga login di satu tab membuat token tab lain kedaluwarsa.
- **Reproduksi di staging** (Playwright + Edge, CSRF aktif, DB sintetis 3307):
  - token tab lama: `KbJdX...`; setelah login ulang di tab lain: `28DJA...` (berbeda),
  - `POST /jasa-jahit` dari tab lama → **419**,
  - halaman dimuat ulang → kiriman yang sama → **302** dan data tersimpan (diverifikasi di tabel `jasa_jahit`).
- `SubmitSekaliJalan` tidak menghasilkan 419 (respons ulangnya 409 atau redirect); throttle menghasilkan 429, bukan 419.
- Konteks pendukung: sesi browser tersebut memang sempat tidak valid sebelum login 12:25:00 (`/chat/pesan` 401 pada 12:24:52), lalu login sukses. POST lain dari browser yang sama (bayar penjahit 12:28, produksi 12:40) berhasil, jadi CSRF secara umum bekerja.

### Kesimpulan

- 419 = **token CSRF halaman lebih lama daripada token sesi**, bukan bukti sesi berakhir.
- Pemicu pasti di browser pengguna tidak dapat dibuktikan dari log server. Paling konsisten dengan halaman/tab lama yang dirender sebelum pembaruan sesi (login ulang) atau dipulihkan dari bfcache, lalu form-nya dikirim.
- Tidak ditemukan bug pada formulir tarif jahit: `@csrf` ada di form, dan pengiriman normal sukses.

### Perbaikan yang diterapkan

- `resources/views/errors/419.blade.php`: pesan diperjelas (token kedaluwarsa karena sesi diperbarui atau tab lama) dan tombol **Masuk Kembali** ke `/masuk`.
- Validasi: Blade dikompilasi tanpa error (`BladeCompiler` + `php -l` PASS); halaman 419 dirender nyata di staging (HTTP 419, 10.628 byte) dan memuat teks/CTA baru.

### Rekomendasi / belum diuji

- Bila 419 muncul: muat ulang halaman yang sedang dikerjakan sebelum mengirim ulang isian.
- Pencegahan otomatis untuk halaman yang dipulihkan dari bfcache (`pageshow` + `event.persisted` → reload) bisa ditambahkan bila owner setuju; belum diterapkan.
- Bila ingin memastikan pemicu aslinya, perlu informasi pengguna: apakah ada login ulang di tab/jendela lain atau tab lama yang dipulihkan saat kejadian.

## Status validasi

- PASS: fast-forward V2, kompilasi Blade 419, render halaman 419 di staging, reproduksi 419 → muat ulang → 302 tersimpan.
- NOT TESTED: keadaan tab/browser pengguna saat 419 produksi (tidak dapat diakses dari sini).
- Tidak ada perubahan pada `main`, tidak ada deploy.
