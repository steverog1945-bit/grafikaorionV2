# Nota cetak: keterangan diskon nota

Tanggal: 23 November 2026
Permintaan pemilik: beri pemberitahuan di nota cetak ketika transaksinya memakai diskon.

## Temuan

Sebelum perubahan, `kasir.print_nota` tidak mencetak diskon sama sekali.

- `app/Http/Controllers/Kasir/KasirController.php::printOpsi()` (baris 1767-1773) mengirim
  `$transaksi`, tetapi tidak menurunkan `diskon` sebagai variabel view tersendiri.
- `resources/views/kasir/print_nota.blade.php` bagian ringkasan hanya mencetak
  Total Cetak / Desain / Finishing, Grand Total, Pembulatan, Uang Diterima, Krg. Bayar, Kembali.
- Akibatnya pada nota `ORG-20261121-020` (id 686) terbaca `Total Cetak : 35.000`
  lalu `Grand Total : 5.000` tanpa penjelasan. Diskon nota memang Rp 30.000
  (`transaksi.diskon`), dan angka Grand Total sudah benar karena `total_bayar`
  disimpan setelah diskon.

Bukti render ERP asli sebelum perubahan:

```
Total Cetak     : 35.000
Grand Total     : 5.000
Uang Diterima   : 30.000
Krg. Bayar      : 0
Kembali         : 25.000
Status Bayar    : LUNAS
Metode Bayar    : Tunai
```

Tidak ada teks "Diskon" di seluruh nota.

## Perubahan

`resources/views/kasir/print_nota.blade.php` — sisipkan satu baris setelah komponen biaya,
sebelum `Grand Total`:

```blade
@if(($transaksi->diskon ?? 0) > 0)
<tr><td class="l">Diskon (Nota)</td><td class="t">:</td><td class="v">- {{ number_format((float) $transaksi->diskon, 0, ',', '.') }}</td></tr>
@endif
```

- Memakai `$transaksi->diskon` yang sudah tersedia dari query `transaksi.*`; controller tidak diubah.
- Hanya tampil bila diskon > 0. Nota tanpa diskon tetap identik.
- Pratinjau Pengaturan Aplikasi memakai objek `$transaksi` tanpa properti `diskon`;
  operator `?? 0` menangani itu tanpa notice, sehingga preview tidak berubah.
- Tidak ada `id`, `name`, `form action`, handler JS, perhitungan, atau jurnal yang disentuh.

## Validasi

- PASS: `git diff --check` bersih.
- PASS: seluruh file Blade lolos kompilasi + `php -l` (0 gagal).
- PASS: render ERP asli `/kasir/print-opsi/686` setelah perubahan menampilkan
  `Diskon (Nota) : - 30.000` antara `Total Cetak` dan `Grand Total`.
- NOT TESTED: cetakan fisik printer thermal/A4 oleh operator.
- BLOCKED: pratinjau `/pengaturan-aplikasi/preview-nota` mengembalikan HTTP 500 karena query
  tabel `sessions` ditolak (SQLSTATE 1045, user root tanpa password) — masalah koneksi sesi
  lokal yang sudah ada, bukan efek baris diskon. Objek contoh di controller memang tidak
  memiliki properti `diskon`, dan `?? 0` menangani kasus itu tanpa notice.
- TIDAK DILAKUKAN: perubahan data historis, jurnal, atau `total_bayar`.

## Risiko

Baris ini hanya menjelaskan angka yang sudah ada; tidak mengubah total tagihan maupun
pembayaran. Nota lama yang dicetak ulang akan otomatis menampilkan keterangan diskon
karena dibaca langsung dari `transaksi.diskon` saat render.
