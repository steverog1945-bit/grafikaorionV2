# Kasir — closing diblokir selama antrean masih berisi nota

Tanggal: 1 Desember 2026
Branch: `feat/thermal-font-ui-20261130`

## Permintaan

User bertanya apakah closing kas bisa dilakukan saat masih ada antrean, lalu meminta guard: **closing tidak boleh dilakukan jika antrean masih ada itemnya**.

## Temuan dari source (sebelum perubahan)

- `KasirController::simpanClosing()` tidak pernah memeriksa antrean. Sesi kas bisa ditutup walaupun masih ada nota berstatus `status_order = 'Menunggu Kasir'` yang belum diterima kasir.
- Antrean didefinisikan di dua tempat dengan query yang sama:
  - `KasirController::waitingList()` (halaman Antrean Baru),
  - `$waitingCount` di `KasirController::index()` (lencana Monitoring Kasir).
  Query: `status_order = 'Menunggu Kasir'` dan `status_nota != 'Dibatalkan'`.
- Satu-satunya jalur penutupan sesi adalah `POST /kasir/closing-simpan` (`simpanClosing`). Tidak ada jalur lain yang menulis `status_lock = 'closed'`.

## Perubahan

### `app/Http/Controllers/Kasir/KasirController.php`

1. Helper baru `antreanMenungguKasir()` — query nota antrean **persis sama** dengan `waitingList()`/`index()`, ditambah join konsumen untuk menampilkan nomor nota dan nama konsumen.
2. `previewClosing()` mengirim `$antreanClosing` ke view.
3. `simpanClosing()` menolak closing di dalam transaksi, setelah baris `kas_harian` dikunci dan hak tutup diperiksa:

   ```text
   Kas belum bisa ditutup: masih ada N nota di Antrean Baru (N-001, N-002, ...).
   Terima atau batalkan nota tersebut dulu, lalu ulangi closing.
   ```

   Tidak ada perubahan pada perhitungan saldo, jurnal selisih, setoran laci, audit, atau status rolling.
4. `kelolaKas()` mengirim `$waitingCount` (jumlah antrean) untuk lencana pada tombol Closing Kas.

### `resources/views/kasir/preview_closing.blade.php`

- Banner peringatan merah di atas rekap: jumlah nota antrean, daftar maksimal 5 nota (nomor, konsumen, waktu order), sisa jumlah bila lebih, dan tautan **Buka Antrean Baru**.
- Tombol **VERIFIKASI & KUNCI KASIR** diberi `disabled` + `aria-disabled="true"` (opacity 40%, cursor not-allowed) dan catatan di bawahnya selama antrean tidak kosong.
- Guard JS pada `submit` form untuk menahan submit implisit (mis. Enter di kolom teks) dengan pesan yang sama. Server tetap memeriksa ulang — tombol nonaktif hanya bantuan tampilan.
- Rekap transaksi/pembayaran/laci tetap bisa dilihat; yang diblokir hanya penutupan sesi.

### `resources/views/kasir/kelola_kas.blade.php`

- Tombol **Closing Kas** menampilkan lencana merah berisi jumlah antrean (contoh: `2`), dengan tooltip bahwa closing diblokir sampai antrean diproses. Varian tombol menjadi secondary saat antrean > 0.

### `tests/Feature/KasClosingPerDivisiTest.php`

- `test_closing_diblokir_selama_masih_ada_antrean` — preview menampilkan peringatan + nomor nota, POST closing ditolak, sesi tetap `open`.
- `test_nota_antrean_yang_dibatalkan_tidak_menghalangi_closing` — nota `Dibatalkan` tidak dihitung sebagai antrean; closing tetap berhasil.

## Perilaku

- Antrean kosong: closing berjalan seperti sebelumnya.
- Antrean berisi: halaman preview tetap terbuka, tombol dikunci, dan POST langsung ke endpoint tetap ditolak dengan pesan jelas.
- Nota yang tidak mungkin diproses bisa dibatalkan lebih dulu (`status_nota = 'Dibatalkan'`), sehingga tidak lagi memblokir closing.
- Cakupan antrean bersifat global (semua kasir), konsisten dengan halaman Antrean Baru dan lencana Monitoring Kasir.

## Validasi

- PASS — `php -l app/Http/Controllers/Kasir/KasirController.php`.
- PASS — `php artisan view:clear && php artisan view:cache`.
- PASS — `git diff --check`.
- PASS — tes terkait closing/kas dengan DB sintetis terisolasi port `3307`: **43 passed (191 assertions)** — `KasClosingPerDivisiTest`, `KasCetakRekapTest`, `KasOpeningRekapTest`, `GerbangLaporanClosingTest`.
- PASS — filter `Kasir` pada DB sintetis: **55 passed (250 assertions)**.
- PASS — browser staging Laravel sintetis (`127.0.0.1:8008`, DB `percetakan_erp_testing` port `3307`, data sintetis):
  - Kelola Kas menampilkan lencana `2` pada tombol Closing Kas.
  - Halaman closing menampilkan peringatan “Kas belum bisa ditutup - masih ada 2 nota di Antrean Baru” beserta `N-STAGING-001` dan `N-STAGING-002`.
  - Tombol submit `disabled = true`, `aria-disabled = true`, `opacity 0.55`, `cursor: not-allowed`.
  - POST langsung ke `/kasir/closing-simpan` ditolak: respons kembali ke halaman closing dengan pesan server “Terima atau batalkan nota tersebut dulu, lalu ulangi closing.” dan sesi kas tetap terbuka.
- NOT TESTED — alur penuh terima nota lalu closing lewat klik browser (dibuktikan oleh tes: nota batal tidak memblokir, dan tes closing dengan antrean kosong tetap PASS).

## Bukti visual (staging sintetis)

- `docs/reviews/assets/kasir-closing-guard/preview-closing-peringatan-antrean.jpg`
- `docs/reviews/assets/kasir-closing-guard/tombol-closing-nonaktif.jpg`

## Keselamatan

- Produksi, `.env`, `oriondb`, kredensial, sertifikat, dan backup: TIDAK DISENTUH.
- Data uji hanya di database sintetis terisolasi `percetakan_erp_testing` (port `3307`); skrip seed menolak berjalan bila nama database bukan database uji.
- Logika bisnis kas, jurnal, stok, RBAC, route, dan PWA service worker tidak diubah.
- Merge/deploy: TIDAK DILAKUKAN.
