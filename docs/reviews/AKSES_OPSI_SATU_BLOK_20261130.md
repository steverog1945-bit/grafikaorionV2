# Pengaturan Hak Akses — dua opsi jadi satu blok

Tanggal: 30 November 2026  
Branch: `feat/thermal-font-ui-20261130`

## Permintaan

User menunjukkan screenshot dua kartu terpisah (amber dan indigo) untuk:

1. **Boleh melihat & mengubah harga**
2. **Boleh menambah Biaya Desain**

Kedua checkbox tampak terlalu besar, dan kedua kartu diminta digabung menjadi **satu blok**. Setelah perubahan, user melaporkan ikon hint menampilkan dua tooltip bertumpukan.

## Perubahan

### `resources/views/akses/index.blade.php`

- Dua kartu (`bg-amber-50/70` dan `bg-indigo-50/70`) diganti dengan satu kartu netral:
  `mb-5 rounded-2xl border border-slate-200 bg-white divide-y divide-slate-100`.
- Tiap opsi menjadi satu baris ringkas `px-4 py-3 flex items-start gap-3`, dipisah oleh `divide-y`.
- Label memakai `span` agar tidak membentuk `div` bersarang di dalam `label`.
- Checkbox dua opsi: `w-6 h-6 rounded-lg` → `w-4 h-4 shrink-0 rounded`.
- `name`, `value`, `id`, ekspresi `checked`, dan kedua `<x-hint>` tidak diubah.

### `resources/views/akses/_matriks.blade.php`

- Checkbox aksi `cek-izin`: `w-6 h-6 rounded-lg` → `w-4 h-4 rounded`.
- Checkbox “Semua” per baris `cek-baris`: `w-5 h-5` → `w-4 h-4`.
- Header `cek-kolom` sudah `w-4 h-4`, jadi semua checkbox sekarang konsisten.
- `data-aksi`, `name="izin[...]"`, dan JS `cek-izin/cek-baris/cek-kolom` tidak diubah.

### `resources/views/components/hint.blade.php`

- Atribut `title="{{ $tip }}"` dihapus dari tombol hint.
- Penyebab dua tooltip: browser menampilkan tooltip native dari `title` di atas tooltip custom `role="tooltip"`.
- `aria-label` tetap ada sebagai nama aksesibel; tooltip custom tetap muncul saat hover/fokus.
- Komentar komponen diperbarui supaya `title` tidak ditambahkan kembali.

## Validasi

- PASS — `php artisan view:clear && php artisan view:cache`.
- PASS — `git diff --check`.
- PASS — staging sintetis terisolasi `http://127.0.0.1:8008`, login `qa_dup`, `GET /setting-akses?role=1` HTTP 200 tanpa `SQLSTATE`, `Whoops`, atau `ErrorException`.
- PASS — DOM compiled: satu blok `divide-y divide-slate-100` berisi kedua input `boleh_lihat_harga` dan `boleh_input_biaya_desain`.
- PASS — DOM compiled: checkbox opsi dan matriks memakai `w-4 h-4 rounded`; hook JS matriks masih ada.
- PASS — browser: dua elemen tooltip custom masih ada, tetapi `title` pada kedua tombol hint bernilai `null`; `aria-label` tetap ada.
- PASS — browser: fokus ke tombol hint membuat tooltip custom `opacity: 1` dan `transform: none`.
- NOT TESTED — pengujian role/user selain `role=1` secara visual; perubahan hanya bersifat CSS/Blade dan tidak menyentuh data RBAC.

## Keselamatan

- File produksi, `.env`, `oriondb`, kredensial, sertifikat, dan backup: TIDAK DISENTUH.
- Logika RBAC, controller, route, model, dan JS matriks: TIDAK DIUBAH.
- Merge/deploy: TIDAK DILAKUKAN.
