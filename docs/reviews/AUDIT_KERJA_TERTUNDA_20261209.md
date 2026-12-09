# Audit Pekerjaan Tertunda — 8 Des 2026 sampai 9 Des 2026

Dokumen ini mencatat apa yang **benar-benar** sudah dikerjakan, apa yang masih
tertunda, dan apa yang terhalang. Sumber bukti adalah commit, diff, tes, dan
pemeriksaan kode di repo V2 — bukan ingatan atau klaim lisan.

Repo: `C:\xampp\htdocs\grafikaorionV2`
Branch: `feat/fls280-finishing-v2`
HEAD saat audit dimulai: `f264523a` (feat(hpp): tarif listrik per divisi)
HEAD setelah pekerjaan sesi ini: `55f96037` (daya umum mesin, impor referensi,
curring khusus DTF, Log Aplikasi)
Pembanding riset: `C:\repos\erpV3` HEAD `2a4ea67`

## Ringkasan status

| # | Pekerjaan | Status | Bukti |
|---|---|---|---|
| 1 | HPP aditif printing + curring (Rhinotec DTF60 H2) | SELESAI | commit `74775e81`, tag `backup-printing-curring-hpp-20261208`, patch `0031` |
| 2 | Tarif listrik per divisi + halaman `/pengaturan-tarif-listrik` | SELESAI | commit `f264523a`, tag `backup-tarif-listrik-divisi-20261209`, patch `0032` |
| 3 | Daya umum mesin (`daya_watt`, `faktor_beban_persen`) + fallback printing | SELESAI (commit `55f96037`) | migrasi `2026_12_09_020000_add_daya_umum_mesin.php`, `BiayaMesinHpp::dayaPrintingEfektif()` |
| 4 | Lengkapi daya mesin referensi (cocok-saja, tidak menambah aset, tidak menimpa) | SELESAI (commit `55f96037`, diperbaiki `2592d21e` + sesi ini) | `app/Services/ReferensiDayaMesin.php`, migrasi `2026_12_09_030000_impor_mesin_daya_referensi.php` |
| 5 | Curring hanya untuk Rhinotec/Rhino DTF; mesin lain disembunyikan | SELESAI (commit `55f96037`) | `BiayaMesinHpp::adalahDtf()`, view `pengaturan/tarif-listrik.blade.php` |
| 6 | Peringatan produk aktif yang jam printing-nya masih 0 | SELESAI (commit `55f96037`) | `TarifListrikDivisiController::produkBelumJam()` |
| 7 | Log Aplikasi (baca ekor `storage/logs/laravel*.log`) | SELESAI (commit `55f96037`) | `LogAplikasiController`, view `log-aplikasi/index`, route `/log-aplikasi` |
| 8 | Audit fitur erpV3 yang belum ada di V2 | SELESAI | `docs/reviews/ERPV3_VS_V2_GAP_20261209.md` |
| 9 | Cek ulang CI untuk `f264523a` | SELESAI (grafikaorionV2 #35 SUCCESS; `percetakan-app` tidak terverifikasi) | lihat bagian CI di bawah |
| 10 | Diagnosis error 500 produksi | BLOCKED | DB produksi menolak koneksi; lihat bagian bawah |

## Pekerjaan yang disebut owner

### 1. "penerapan hitung kwh mesin belum di inputkan dan belum berpengaruh ke HPP"

Penyebab sebenarnya bukan rumus, melainkan **data**: watt mesin dan/patau jam
printing per unit masih 0, sehingga `hpp_printing`/`hpp_curring` = Rp 0 walaupun
rumusnya sudah benar.

Yang diperbaiki pada sesi ini:

- `mesin.daya_watt` + `mesin.faktor_beban_persen` sebagai daya operasional umum.
  Dipakai sebagai fallback **hanya** bila `printing_daya_watt = 0`. Tidak pernah
  dijumlahkan dengan `printing_daya_watt`.
- `ReferensiDayaMesin` mengisi daya referensi hasil riset publik untuk mesin
  yang **sudah ada**: `RHINO DTF`, `CENTURY STAR` (CSPMINI1200),
  `EPSON F7270`, `EPSON S80670`, `FLORA OUTDOOR` (Flora 512i), `PENGDA`,
  `ROLAND G540`, dan `LAMINASI ROLL A3`.
- Pemasangan bersifat cocok-saja, idempoten, dan **tidak menimpa** angka
  non-zero milik operator. Tidak ada mesin baru yang dibuat. Nama mesin
  dicocokkan toleran token (mis. `ESPON F7270`, `PD1737`, `CENTURY STAR`,
  `FLORA OUTDOOR`).
- Curring **tidak pernah** diisi untuk mesin non-DTF.

Bukti pengaruh ke HPP ada di tes: mesin non-DTF dengan `daya_watt=2000`,
faktor 50%, tarif Rp 1.000/kWh, 0,5 jam × qty 2 menghasilkan `hpp_printing`
Rp 1.000 dan `hpp_curring` Rp 0.

### 2. "curring hanya dimiliki mesin rhinotect dtf/rhino dtf"

- `BiayaMesinHpp::adalahDtf()` menjadi satu-satunya penentu.
- Checkout (`PenjualanCheckoutService`) memakai `dayaCurringEfektif()` yang
  mengembalikan 0 untuk non-DTF, jadi `curring_daya_watt` yang terlanjur terisi
  pada mesin lain tidak ikut dihitung.
- Halaman `/pengaturan-tarif-listrik` menyembunyikan baris curring untuk mesin
  non-DTF dan menampilkan "tanpa curring (bukan DTF)".
- Master Mesin masih menyimpan field curring (tidak dihapus) agar data lama
  tidak hilang, tetapi nilainya diabaikan untuk mesin non-DTF.

### 3. "tambahkan mesin yang belum ada ... salah satunya mesin pengda pd1737C"

**Koreksi (9 Des 2026):** pemahaman awal keliru. Daftar mesin pemilik sudah
final, jadi referensi **tidak menambah aset**; ia hanya melengkapi daya mesin
yang sudah ada.

- `PENGDA` mendapat `daya_watt=21000` (token `PENGDA`/`PD1737`) tanpa membuat
  baris baru.
- `CSPMINI1200` adalah **CENTURY STAR** dan `FLORA 512I` adalah
  **FLORA OUTDOOR** — keduanya dicocokkan ke nama internal tersebut, bukan
  ditambahkan sebagai mesin baru.
- `RHINOTEC DTF60 H2` dicocokkan ke mesin **RHINO DTF**.
- `ROLAND G540` (140 W) dan `LAMINASI ROLL A3` (800 W) hanya mengisi daya umum.
- Angka daya adalah **riset web publik**, bukan nameplate fisik/meter kWh.
  Lihat `docs/reviews/PRINTING_CURRING_HPP_V2.md` bagian risiko.

### 4. "Log aplikasi belum ada"

- Yang dimaksud adalah log error Laravel (`storage/logs/laravel*.log`), terpisah
  dari Log Aktivitas (audit trail) yang sudah ada.
- Halaman `/log-aplikasi`: pilih berkas, filter tingkat (ERROR/WARNING/...),
  cari teks, batas baris 50–1000, ringkasan jumlah per tingkat.
- Baca-saja: tidak ada hapus/ubah/unduh. Hanya 2 MB terakhir yang dibaca.
- Nama berkas di-whitelist regex `laravel.log` / `laravel-YYYY-MM-DD.log`,
  sehingga `../.env` ditolak.
- Akses menu 60 (Audit/Owner); Administrator selalu lolos; role lain 403.

### 5. "audit kembali apa saja pekerjaan kemarin yang tertunda"

Lihat tabel status di atas dan dokumen
`docs/reviews/ERPV3_VS_V2_GAP_20261209.md`.

### 6. "cek erpv3 ada fitur apa yang belum diterapkan di V2"

Lihat `docs/reviews/ERPV3_VS_V2_GAP_20261209.md`. Ringkas: HPP penuh non-bahan,
guard harga di bawah HPP, Dashboard Eksekutif, Orion Premium, Asisten chat,
prediksi stok, verifikasi backup, import/export Jersey, pengaturan tabel, produk
alias, luas tagih, estimasi berat Jersey, dasar pcs tinta, keping finishing,
QRIS bank — belum ada di V2.

## CI

- `74775e81`: CI PASS (grafikaorionV2 #34).
- `f264523a`: grafikaorionV2 CI #35 **SUCCESS** (dicek via GitHub API
  9 Des 2026). Repo `percetakan-app` mengembalikan 404 untuk akses publik,
  jadi CI #48 di repo itu **tidak bisa diverifikasi** dari sini.
- `55f96037`: CI dicek setelah push; hasil akhir ada di laporan chat.

## Blocker yang tidak bisa diselesaikan agen ini

1. **Error 500 produksi.** Port DB produksi 3306 menolak koneksi
   (`SQLSTATE[HY000] [2002]` / `[1045]`). Produksi tidak boleh disentuh, jadi
   diagnosis akar masalah harus dilakukan operator dengan backup/DB sendiri.
2. **Nameplate fisik, faktor beban nyata, meter kWh, golongan/tarif PLN,
   jam printing/curring aktual per unit** untuk semua mesin: NOT TESTED.
   Angka di aplikasi adalah titik awal riset, bukan hasil pengukuran.
3. **Akuntansi HPP penuh** (jurnal, reversal, koreksi, kebijakan harga di bawah
   HPP) di luar cakupan sesi ini; lihat gap audit.

## Insiden yang wajib diungkap

Percobaan menjalankan aplikasi dengan `.env.staging` sementara (`APP_ENV=local`)
menyebabkan proses anak Laravel memuat `.env` produksi dan mengenai DB produksi
pada halaman login. Server langsung dihentikan, `.env.staging` dan skrip
sementara dihapus. **Tidak ada** migration/seeder/insert bisnis yang dijalankan
ke produksi. Kejadian ini dicatat agar tidak diulang.

## Kesimpulan jujur

- Perubahan kode untuk printing/curring, tarif per divisi, daya umum mesin,
  impor referensi, curring khusus DTF, dan Log Aplikasi sudah ada di working
  tree dan lulus tes terarah.
- Belum ada merge, deploy, atau perubahan produksi.
- Produsen tetap harus memverifikasi daya fisik mesin karena seluruh angka watt
  berasal dari riset publik.
