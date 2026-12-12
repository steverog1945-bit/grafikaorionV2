# Foreign Key Kritis

Migrasi `2026_12_12_010000_tambah_foreign_key_kritis` menambahkan foreign key
pada kolom referensi uang dan stok. Daftar lengkapnya ada di `$fks` pada berkas
migrasi tersebut.

## Sebelum deploy ke database berisi data

Migrasi akan gagal bila masih ada referensi yatim, dan itu disengaja. Periksa
setiap pasangan tabel lebih dulu:

```sql
SELECT COUNT(*) AS yatim
FROM <tabel> k
LEFT JOIN <acuan> r ON r.<kolom_acuan> = k.<kolom>
WHERE k.<kolom> IS NOT NULL AND r.<kolom_acuan> IS NULL;
```

Pasangan yang diperiksa:

| Tabel | Kolom | Acuan |
| --- | --- | --- |
| finishing | id_bahan, id_kategori, id_mesin, id_satuan | bahan_baku, kategori, mesin, satuan |
| finishing_alias | id_finishing | finishing |
| harga_siap_cetak | id_produk, id_golongan | produk, golongan_konsumen |
| jersey_order_potong_stok | id_bahan, jersey_order_id | bahan_baku, jersey_orders |
| jersey_sublime_potong_stok | id_bahan, jersey_order_id | bahan_baku, jersey_orders |
| jersey_sublime_usage | id_bahan, id_user, jersey_order_id | bahan_baku, users, jersey_orders |
| kas_harian | id_user | users |
| pembayaran_hutang | id_user | users |
| pembayaran_riwayat | id_kas, id_transaksi | kas_harian, transaksi |
| pemakaian_tinta | id_bahan, id_mesin | bahan_baku, mesin |
| produk | id_mesin | mesin |
| produk_finishing | id_finishing, id_produk | finishing, produk |
| setting_harga | id_golongan, id_satuan, id_satuan_berlaku | golongan_konsumen, satuan |
| transaksi_detail_bahan_pakai | id_bahan, id_detail | bahan_baku, transaksi_detail |
| transaksi_detail_finishing | id_detail, id_finishing | transaksi_detail, finishing |

Baris yatim harus dibersihkan atau diperbaiki dulu, bukan dengan menonaktifkan
migrasi.

## Aturan hapus

- `cascade`: baris anak ikut terhapus (alias finishing, potong stok jersey,
  pivot produk-finishing, baris bahan/finishing milik detail transaksi).
- `set null`: referensi opsional (master finishing, pemilik kas/hutang bila
  kolomnya boleh kosong, mesin pada produk, satuan pada setting harga).
- `restrict`: histori tidak boleh kehilangan acuannya (bahan, mesin, golongan,
  transaksi, pemilik kas harian).
