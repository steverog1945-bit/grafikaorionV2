# Keranjang Input Pesanan: Tampilkan Pcs Barang (24 November 2026)

Status: PASS (gate JS + PHPUnit wrapper). Belum diuji di browser sungguhan.

## Masalah

Kartu keranjang hanya menampilkan `Qty ${item.qty_hitung}` tanpa satuan. Untuk
produk bermetode hitung `ukuran`, `qty_hitung` bukan jumlah barang:

```
qty_hitung = (p / 100) x (l / 100) x qty_input   // satuan m2
qty_input  = qty yang diketik kasir              // satuan pcs
```

Akibatnya angka `2` di keranjang bisa berarti 2 m2, padahal jumlah barang
fisiknya 5 pcs. Angka pcs hanya muncul setelah nota disimpan, di halaman
pembayaran (`kasir/form_pembayaran.blade.php`: `{{ angka($item->qty, 4) }} pcs`).

## Perbaikan

`resources/views/penjualan/create.blade.php`:

- Fungsi murni baru `labelQtyKeranjang(item)` di dekat `renderCart()`.
- Kartu keranjang memanggil fungsi itu, jadi aturan tampilnya satu sumber.
- Aturan label:

| Jenis item | Tampilan di keranjang |
|---|---|
| Produk `ukuran` | `Qty <luas> m2 &middot; <qty_input> pcs` |
| Produk per lembar (`quantity`) | `Qty <qty_hitung> pcs` |
| Jasa | `Qty <qty_hitung> Jasa` |

Angka `qty_input` sudah ada di objek item keranjang (`itemData.qty_input =
res.qty_input`, sumbernya `input_qty_ukuran` / `input_qty_biasa`), jadi tidak
ada field form, payload, atau logika server yang diubah. Server menyimpan
`qty_input` sebagai `transaksi_detail.qty`, angka yang sama yang dipakai
halaman pembayaran.

`pcs` sengaja tidak ditampilkan dua kali untuk produk per lembar karena
`qty_hitung`-nya memang sudah pcs. Jika `qty_input` kosong pada item lama,
label pcs tidak dikarang.

## Test

- `tests/js/keranjang-qty-gate.mjs` (baru): mengekstrak fungsi ASLI dari blade,
  7 pemeriksaan (ukuran, quantity, jasa, desimal, qty_input kosong, pemanggilan
  helper, tidak ada label lama).
- `tests/Feature/KeranjangQtyGateTest.php` (baru): menjalankan gate itu dari
  PHPUnit, skip dengan alasan bila Node tidak ada.
- `tests/js/keranjang-hapus-gate.mjs`: perbaikan test debt. Gate ini sudah
  gagal di HEAD sebelum perubahan karena `hapusItem()` memanggil
  `peringatanKelompokMinOrder()` yang tidak distub. Kini distub no-op;
  ke-10 pemeriksaan lulus kembali.

```
node tests/js/keranjang-qty-gate.mjs   => HASIL: PASS (7)
node tests/js/keranjang-hapus-gate.mjs => HASIL: PASS (10)
php vendor/phpunit/phpunit/phpunit --filter KeranjangQtyGateTest --no-coverage
                                       => OK, 1 test, 4 assertions
```

## Batasan

- Belum ada smoke test browser: perlu operator menambah produk 'ukuran'
  (mis. 100 x 100 cm, qty 5) lalu memeriksa kartu keranjang menampilkan
  `Qty 5 m2 · 5 pcs`, dan AC210 55 lembar menampilkan `Qty 55 pcs`.
- Tidak ada perubahan pada halaman pembayaran, nota cetak, database, atau
  business logic. Produksi tidak disentuh.
