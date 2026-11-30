# Jersey — pagar qty ukuran sebelum simpan

Tanggal: 30 November 2026  
Branch: `feat/thermal-font-ui-20261130`

## Permintaan

User menemukan error saat uji nota Jersey dengan daftar pemain:

```text
Lines.1.size_quantities.17 must be an integer
```

Perilaku sebelumnya: data memang tidak tersimpan, tetapi form sudah reload dulu, lalu error baru muncul di daftar `$errors` atas halaman. User minta error tidak didiamkan dan tombol simpan punya guard supaya tidak menjalankan simpan sebelum qty diperbaiki.

## Akar masalah (dari source)

- Input qty memakai `type="number"` tanpa `step="1"`.
- Form create memakai `novalidate`, jadi browser tidak menahan desimal/teks.
- Tiga handler submit (`create`, `edit-lines`, susulan di `show`) sudah mencegah submit ganda dan kelengkapan dropdown, tetapi **tidak memeriksa nilai `.input-qty-ukuran`**.
- Rule server `lines.*.size_quantities.* => nullable|integer|min:0` tetap benar; pesannya berbahasa Inggris dan hanya muncul setelah reload.
- Fungsi preview/cek-kelengkapan meng-cast `(int)` sehingga masalah baru terlihat saat simpan.

## Perubahan

### `resources/views/jersey/orders/_size-helper.blade.php`

- Menambah `window.periksaSizeQuantitiesJersey(form)`:
  - Melewati input yang `disabled` (mode Daftar Pemain memang tidak mengirim qty).
  - Menerima kosong, `0`, atau bilangan bulat `/^\d+$/`.
  - Menolak desimal, teks, notasi ilmiah, dan nilai negatif.
  - Menandai field dengan `ring-2 ring-rose-400 bg-rose-50/40`.
  - Mengembalikan pesan per barang + nama ukuran, misalnya:
    `Barang #1, ukuran L: qty harus bilangan bulat 0, 1, 2, ... (yang diketik: "1.5")`.
- Saat mengetik, tanda merah langsung muncul/hilang sehingga error tidak menunggu klik simpan.

### Tiga handler submit

- `resources/views/jersey/orders/create.blade.php`
- `resources/views/jersey/orders/edit-lines.blade.php`
- `resources/views/jersey/orders/show.blade.php` (barang susulan)

Guard ditaruh di dalam audit kelengkapan, sebelum `if (kurang.length > 0)` dan sebelum `sedangMenyimpan = true` / `this.submit()`:

```js
const galatQty = window.periksaSizeQuantitiesJersey
    ? window.periksaSizeQuantitiesJersey(this)
    : [];
if (galatQty.length) {
    const qtySalah = this.querySelector('.input-qty-ukuran.ring-rose-400');
    if (qtySalah) qtySalah.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
kurang.push(...galatQty);
```

Jadi semua kekurangan — termasuk qty bukan bilangan bulat — muncul dalam satu popup yang sama, dan `this.submit()` tidak pernah dipanggil bila masih ada galat.

### `resources/views/jersey/orders/_line-card-fields.blade.php`

- Input qty mendapat `step="1"` dan `title="Qty harus bilangan bulat (0, 1, 2, ...)"`.
- Untuk kartu yang dirender server (edit/susulan), error Laravel `lines.{idx}.size_quantities.{sizeId}` kini tampil merah tepat di bawah input yang bersangkutan, bukan hanya di daftar atas halaman.

### `app/Http/Controllers/Jersey\JerseyOrderController.php`

- Pesan validasi kustom untuk `lines.*.size_quantities.*` di `store()`, `updateLines()`, dan `storeLineSusulan()`:
  `Qty per ukuran harus bilangan bulat 0 atau lebih (misal 2). Periksa qty yang berisi desimal atau teks.`
- Rule `nullable|integer|min:0`, logika harga, stok, jurnal, RBAC, dan nomor order tidak diubah.

## Validasi

- PASS — `php -l app/Http/Controllers/Jersey/JerseyOrderController.php`.
- PASS — `php artisan view:clear && php artisan view:cache`.
- PASS — `git diff --check`.
- PASS — `node --check` pada JS helper `_size-helper.blade.php`.
- PASS — compiled view mengandung `periksaSizeQuantitiesJersey` dan `galatQty` di create/edit/show.
- PASS — tes Jersey dengan DB sintetis terisolasi port `3307`: **27 passed, 155 assertions** (`JerseyE2ETest`, `JerseyOrderHttpTest`, `JerseySizeAnakTest`).
- PASS — deteksi Impeccable hanya satu warning lama `gray-on-color` di `_line-card-fields.blade.php:130`, di luar baris yang diubah.
- FAIL — `php artisan test --filter=Jersey` tanpa override DB gagal karena PHPUnit memakai `127.0.0.1:3306` dan kredensial lokal ditolak; ini masalah konfigurasi lingkungan, bukan kegagalan kode.
- NOT TESTED — klik tombol simpan sungguhan di browser dengan data akun sintetis; akun uji tidak lagi dapat login setelah suite tes menyentuh DB uji. Guard diverifikasi dari source, compiled view, dan `node --check`.

## Keselamatan

- File produksi, `.env`, `oriondb`, kredensial, sertifikat, dan backup: TIDAK DISENTUH.
- Controller hanya mendapat pesan error; rule validasi dan logika bisnis tidak diubah.
- Merge/deploy: TIDAK DILAKUKAN.
