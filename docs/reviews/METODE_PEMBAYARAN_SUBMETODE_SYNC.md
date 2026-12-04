# Fix: metode-label & metode pembayaran selalu "Tunai" pada pilihan Transfer/QRIS

## Keterangan Q3 (jujur)
Keterangan user: pada **input pembayaran — ringkasan tagihan — di atas tombol
Bayar**, `metode = Tunai`; "semua yang transfer metodenya tunai di input
pembayaran ini"; **tidak ada hubungannya dengan koreksi metode**. (Pada konteks
berjalan field ini berada di `kasir/form_pembayaran.blade.php`; `metode-label`.)
Nota contoh `ORG-20261202-024` **tidak dapat diverifikasi** karena tidak ada
akses produksi `oriondb` dan tidak ada data di repo; akar masalahnya ditemukan
dari **kode**.

## Akar masalah (bug sungguhan, ditemukan dari kode)
`form_pembayaran.blade.php`, `pilihSubMetode(mode)`:

1. Opsi Transfer/QRIS adalah **`<button type="button" class="submetode-btn">`
   di dalam `<label id="metode-transfer-qris">`. Konten **interaktif di dalam
   `<label>` TIDAK mengaktifkan kontrol yang dilabeli** (spec HTML label
   activation). `metode-transfer` (`sr-only`, **checked** default `metode-tunai`)
   tidak pernah dicentang.
2. `pilihSubMetode` hanya mengganti `radio.value`, **tidak `radio.checked`**.
3. Hanya memanggil `setTimeout(calculateInvoice, 0)`. `metode-label` dihitung
   `metodeTerpakai = [...querySelectorAll('[name="metode_pembayaran"]:checked',
   ...)]`; `getMetodePembayaran()` membaca `input[name="metode_pembayaran"]:
   checked`. Karena `metode-tunai` tetap `checked`, label tampil **"Tunai"** dan
   `proces-bayar` mengirim `metode=Tunai`. Tidak terkait `KoreksiMetode*`.
4. `.checked = true` **tidak memicu event `change`** bawaan; `onchange`
   `onMetodePembayaranChange()` tak akan jalan otomatis; `wrapper-bank` /
   `toggleBankField()` tak disinkron.

## Perbaikan (`pilihSubMetode`, hanya view; tidak ada perubahan server/kontrak)
- `radio.checked = true;` (radio group otomatis membatalkan `metode-tunai`).
- Nilai dinamis tetap: `Transfer`/`QRIS BRI`.
- `onMetodePembayaranChange();` dipanggil eksplisit (pill style + `wrapper-bank`
  + `toggleBankField` + rekalkulasi `metode-label`/kembalian). `setTimeout(
  calculateInvoice,0)` dihapus. Panel sub-metode & QRIS `setBankTujuan('')` tetap.
- **Tidak ada perubahan `id`,`name`,`form action`,event handler existing,kontrak
  server,RBAC,route; `KoreksiPembayaranService` tidak disentuh.** Koreksi
  metode lama tetap ada dan tidak terkait.
- **Bukan** penyuntingan kembali `pembayaran_riwayat`; tidak ada hubungan dengan
  koreksi metode.

## Test
`tests/Feature/MetodePembayaranSubmetodeSyncTest.php` (baru, 2 test / 10
assertion): `radio.checked=true`, `onMetodePembayaranChange()`, nilai dinamis,
tanpa `setTimeout(calculateInvoice)`, metode-label & submit dari `:checked`,
tidak memanggil koreksi. **PASS.**

## Validasi
- **PASS**: `MetodePembayaranSubmetodeSyncTest`, `KoreksiMetodePembayaranTest`
  6/6, `KasSesiTest`? lihat NOT TESTED, `FormKonsumenDanSkripTest`, `php artisan
  view:clear`, `git diff --check`.
- **NOT TESTED**: `KasSesiTest::test_closing_menghitung_pembayaran_setelah_
  tengah_malam_dan_mengabaikan_sebelum_sesi` **gagal di lingkungan ini pada
  committed HEAD TANPA perubahan ini** (bukti: `git stash` blade -> tetap gagal;
  `Session missing expected key [success]`, kemungkinan kondisi waktu/DB uji);
  bukan regresi Q3. Klik manual browser nyata nota ORG-20261202-024 TIDAK
  dilakukan; tidak ada akses produksi.
- Tidak ada akses `oriondb`,`.env`,server; merge/deploy tidak dilakukan.
