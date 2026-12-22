# Salin Tagihan di Riwayat Penjualan (staging, 22 Desember 2026)

Branch uji: `test/copy-tagihan` (worktree staging) · **Belum diterapkan ke V2** atas permintaan owner.

## Tujuan

Operator mengirim ringkasan tagihan ke konsumen (WhatsApp, dsb.) langsung dari baris Riwayat Nota, tanpa membuka detail nota satu per satu. Isi: nomor nota, tanggal pesan, nama konsumen, total tagihan, DP/terbayar dan sisa bila sudah DP (atau LUNAS), serta rekening tujuan transfer dari Master Bank.

## Perubahan

- `app/Http/Controllers/PenjualanController.php` - `riwayat()` mengirim `$bankPerusahaan` (`App\Models\Bank::orderBy('nama_bank')->get()`).
- `resources/views/penjualan/riwayat.blade.php`:
  - tombol **Salin** per baris (disembunyikan untuk nota `Dibatalkan`),
  - `data-*` berisi nota, tanggal, konsumen, total, dan total terbayar (dihitung dari `pembayaran_riwayat` non-void - sumber yang sama dengan kolom status),
  - teks disusun JS dan disalin lewat Clipboard API bila secure context, atau cadangan textarea + `execCommand('copy')` untuk akses http:// LAN,
  - tombol berubah menjadi "Tersalin" selama 1,8 detik sebagai umpan balik.
- `tests/Feature/SalinTagihanRiwayatTest.php` - 2 tes.

Contoh teks yang disalin (nota DP):

```
*TAGIHAN PEMBAYARAN - ORION GRAFIKA*
No. Nota : PJ-20261222-0002
Tanggal  : 22 Des 2026 14:33
Konsumen : IBU SARI
Total    : Rp 1.200.000
Sudah dibayar (DP): Rp 300.000
Sisa tagihan     : Rp 900.000

Transfer ke:
- BCA 1234567890 a.n PT ORION GRAFIKA
- BRI 002101000123301 a.n PT ORION GRAFIKA
```

## Validasi

- PASS `php -l` controller.
- PASS PHPUnit (staging, DB sintetis 3307): `SalinTagihanRiwayatTest` 2 tes / 11 assertion; regresi `QueryCountTest`, `DateValidationTest`, `PenjualanSusulanModeTest`, `EditNotaSelisihTest`, `NotaKoreksiCetakTest`, `DesainInputDanCetakNotaTest`, `CatatanAwalRegresiTest`, `JasaJahitNotaTercatatTest` - total 75 tes / 310 assertion OK.
- PASS uji browser nyata (Playwright + Edge, server PHP staging + CSRF):
  - Clipboard API (secure context): teks DP dan LUNAS sesuai contoh di atas.
  - Fallback `execCommand` (mensimulasikan akses http LAN): teks identik tersalin.
  - Baris `Dibatalkan`: tombol tidak dirender (0).
- Screenshot: `storage/app/public/tagihan-demo/riwayat-penuh.png` dan `baris-dp-tersalin.png` (di V2, sementara; hanya untuk ditampilkan).

## Catatan RBAC (perlu keputusan owner)

Tombol dibungkus `@bolehHarga` seperti kolom Total. **Operator Desain secara bawaan TIDAK boleh melihat harga** (`roles.boleh_lihat_harga = 0`; lihat `App\Support\AksesHarga`), jadi role itu tidak akan melihat tombol Salin apa pun. Pilihan: (a) owner mengaktifkan "boleh lihat harga" untuk Operator Desain (izin besar - membuka semua angka harga), atau (b) fitur tetap hanya untuk role berharga, atau (c) dibuat varian teks tanpa nominal (kurang berguna untuk menagih). Belum diputuskan; implementasi sekarang memakai (b)/(a bila owner mengubah setting).
