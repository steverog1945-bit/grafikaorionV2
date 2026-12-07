# Audit Fix - Produksi Point 3 & Metode Pembayaran (7 Desember 2026)

Status: diterapkan ke `feat/fls280-finishing-v2`; staging tervalidasi, V2 tidak dijalankan terhadap DB produksi.
Basis: `2378c8db` (patch audit v3 sudah terpasang).

## Commit yang diterapkan

| Commit | Isi |
|---|---|
| `268fbbf9` | `fix(kasir)`: form pembayaran membaca metode yang sudah diterima (Transfer/QRIS, bank, riwayat pembayaran). |
| `789a0f09` | `fix(produksi)`: `PesanError::untuk` pada dua catch, `max:1000000` qty, guard divisi `pastikanDivisiDetail()`. |
| `abd0f16e` | `fix(produksi)`: tolak qty non-finite dan pindahkan audit `pemakaianBersama` ke dalam transaksi stok. |
| `3ed3869c` | `test(produksi)`: `PemakaianBahanAktualGuardTest` + pembaruan `Tahap3OutdoorMinTest`. |

## Detail perbaikan

### Kasir - metode pembayaran (commit `268fbbf9`)

- `KasirController::bayarForm` ikut membaca `pembayaran_riwayat.id_bank` + `bank_perusahaan.nama_bank`.
- Nota lunas: radio metode mengikuti pembayaran terakhir; kartu bank terakhir tersorot; label "Metode" menampilkan metode yang sudah diterima (mis. `Transfer BCA`), bukan radio default Tunai.
- Blok "Pembayaran Tercatat" menampilkan tanggal, metode + bank, dan nominal.
- Nota belum lunas tetap default Tunai agar input berikutnya tidak terpilih otomatis.
- Tidak mengubah `prosesBayar()`, jurnal, `kas_harian`, route, atau validasi.

### Produksi Point 3 (commit `789a0f09`, `abd0f16e`)

- `ProduksiController`: pesan `QueryException` tidak lagi bocor ke layar; qty dibatasi `max:1000000`; aksi `simpanBahanAktual`, `dataBahanAktual`, dan `pemakaianBersama` memakai guard divisi yang sama dengan `buktiSelesai`.
- `PemakaianAktualService`: qty `INF`/`NaN` ditolak; audit `pemakaianBersama` ditulis di dalam `DB::transaction` yang sama dengan mutasi stok, sehingga kegagalan audit membatalkan stok dan kartu stok.
- `resources/views/produksi/index.blade.php`: atribut `max="1000000"` pada dua input qty (tanpa perubahan visual).
- `Tahap3OutdoorMinTest` disesuaikan dengan kebijakan `min_luas_total` yang tidak lagi hard-block; `biaya_minimum` 20.000 diharapkan.

## Koreksi temuan: idempotensi `pemakaianBersama` sudah ada

Audit sebelumnya menandai `pemakaianBersama` belum idempoten. Pemeriksaan lanjutan **membantah** klaim itu:

- `bootstrap/app.php` memasang `App\Http\Middleware\SubmitSekaliJalan` pada **grup `web`** untuk semua permintaan tulis, dan `resources/views/layouts/app.blade.php` mengisi `submit_id` otomatis pada form yang dikirim browser.
- Kunci cache memakai `route + path + user + submit_id + sidik isi`, jadi kiriman ulang identik diterima tanpa menjalankan controller lagi; pesan yang dilihat operator diakhiri `(Kiriman ulang tidak dicatat dua kali.)`.
- **Tidak ada perubahan kode produksi** yang diperlukan. Percobaan menambah token `submit_id` di controller justru berbahaya: token yang dibekukan saat render akan memblokir pemakaian sah berikutnya dari halaman yang sama selama 15 menit. Perubahan itu dibatalkan dan file dipulihkan identik dengan V2.
- Yang ditambahkan hanya **tes regresi** di `PemakaianBahanAktualGuardTest`:
  - `test_submit_ganda_pemakaian_bersama_hanya_memotong_stok_sekali` — POST dua kali dengan token sama: stok tetap 95 dan hanya 1 baris `kartu_stok`.
  - `test_token_submit_berbeda_tetap_mencatat_pemakaian_sah_berikutnya` — dua pemakaian sah dengan token berbeda keduanya tercatat.
- Hasil: `PemakaianBahanAktualGuardTest` **10 lulus (38 assertion)**.

Sisa risiko yang nyata: dua **tab/perangkat berbeda** selalu menghasilkan `submit_id` berbeda, jadi bukan duplikasi teknis melainkan dua input manual. Pencegahan berlapis di level itu memerlukan keputusan bisnis (mis. kunci per `id_detail` + `id_bahan` per menit), bukan perbaikan bug.

## Validasi

- Staging full suite: **1.631 lulus, 116 skip, 0 gagal, 7.492 assertion** (377 detik).
- `KasirFormPembayaranMetodeTest`: 5 lulus (29 assertion).
- `PemakaianBahanAktualGuardTest`: 10 lulus (38 assertion) setelah tes idempotensi ditambahkan.
- `Tahap3OutdoorMinTest`: 12 lulus.
- Regresi kasir/pembayaran: 56 lulus (291 assertion).
- File V2 yang diterapkan **hash SHA-256 identik** dengan file staging yang diuji; `php -l` dan `git diff --check` bersih.
- V2 tidak dijalankan terhadap DB/`.env` V2. Bukti tes berasal dari staging dengan file identik.
- Verifikasi UI berbasis render HTML server + tes, **bukan** tangkapan layar browser.

## Backup

- Tag `backup-pre-produksi-20261207` = `268fbbf9` (keadaan sebelum perbaikan Produksi).
- Branch `backup/fls280-20261207-268fbbf9` = `268fbbf9`.
- Salinan file asli + patch per commit: `C:\Users\User\AppData\Local\Temp\opencode\backups\20261207\`.
- Patch gabungan staging: `C:\Users\User\AppData\Local\Temp\opencode\audit-fixes-v4-staging.patch` (hanya referensi; tidak di-commit).

## Belum diterapkan / keputusan owner

- `tools/backup-v2-database.sh/.ps1`: hardening sudah diuji di staging, tetapi **tidak** diterapkan ke V2 karena working tree berisi kredensial dan tidak boleh di-commit. Perlu sanitasi kredensial oleh owner sebelum patch ini dipakai.
- Stok negatif pada koreksi bahan aktual (keputusan bisnis).
- Idempotensi `pemakaianBersama` (double-submit).
- Performa `/kasir/monitoring` dan `/akuntansi/neraca`.
- Enkripsi backup default dan retensi `monitoring_events`.
