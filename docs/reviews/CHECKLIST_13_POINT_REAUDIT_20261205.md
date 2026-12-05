# Audit Ulang 13 Point — V2 (5 Des 2026)

Dokumen ini mengecek kembali 13 point yang diminta owner pada rangkaian sesi
2–4 Desember 2026. Status diambil dari kode V2 saat ini, bukan dari laporan lama.
Bukti uji terbaru ada di `docs/reviews/CHAT_JERSEY_SUBLIME_V2_PORT_20261205.md`
dan `docs/reviews/POINT3_BAHAN_AKTUAL_AMAN_V2.md`.

| # | Permintaan | Status V2 5 Des 2026 | Bukti / catatan |
|---|---|---|---|
| 1 | Produk `PVC ID Card 1 sisi`, divisi KONICA MINOLTA A3, Rp 8.000/pcs | **TIDAK DAPAT DIVERIFIKASI DARI REPO** | Perubahan ini data langsung di DB lokal saat itu (`id_produk=197`), tidak ada seeder/migration yang menambahkannya. Migration `2026_11_23_100000_koreksi_konversi_dan_harga_pvc_id_card.php` justru menetapkan PVC ID Card bertier 10.000/9.500/9.000/8.500. Perlu dicek owner di DB V2 live; jangan jalankan migration itu setelah produk baru dibuat tanpa review. |
| 2 | Hint modal Perbarui Finishing terlalu panjang | **SELESAI kode V2** | Commit `19055a37` (`resources/views/finishing/index.blade.php`). Tampilan browser **NOT TESTED**. |
| 3 | Laporan/hint FLS280 panjang; rangkum & persingkat | **SELESAI kode V2** | Termasuk commit `19055a37`; aturan FLS280 di `docs/reviews/FLS280_FINISHING_RULES_PORTING_V2.md`, prefill lebihan `b7d13536`. Browser penuh **NOT TESTED**. |
| 4 | Ketimpangan pengurangan stok FLS280/bahan lain/lem china/solvent | **SELESAI mode aman; PARSIAL untuk akuntansi selisih** | `PemakaianAktualService` + migration `qty_estimasi/is_aktual`, endpoint produksi, UI modal. Test `PemakaianAktualServiceTest` 4/4 (49). Belum: jurnal `postSelisihPersediaan`, laporan `Selisih Bahan`, uji batal setelah pemakaian aktual. |
| 5 | Notice chat ke taskbar + hilangkan notifikasi jika terbaca + status dibaca | **SELESAI kode V2** | `ChatController` (`dibaca`, `dibaca_total`, `sudah_dibaca`), `_chat-sticky.blade.php` (`setAppBadge`, judul tab, `kabari`, `tutupNotifAktif`, `labelBaca`), `chat_baca`. Test `ChatStickyNoteV2Test` 29/29 (150). Aplikasi benar-benar tertutup (Web Push) **PARSIAL**. |
| 6 | Motion buka/tutup chat & sticky note | **SELESAI kode V2** | `sk-chat-in/out`, `sk-closing`, `sk-panel` slide+fade, `inert`, `prefers-reduced-motion`; Vite build PASS. Uji visual/mobile **NOT TESTED**. |
| 7 | Kerjakan di staging dulu, uji, jangan sentuh lokal | **SELESAI** | Jersey Sublime UI + test dijalankan di staging (`orion-fls280-staging`) 4/4 (50) sebelum diport ke V2. V2 hanya diubah setelah staging PASS. |
| 8 | Jersey: Sublime Paper & Tinta Sublime tidak terpotong | **SUPERSEDED — sudah SELESAI** | `JerseyStokService::potong()` kini memanggil `JerseySublimeStokService::potong()`. |
| 9 | Uji dulu sebelum memberi status SELESAI | **SELESAI** | `JerseySublimeStokTest` dijalankan di staging lalu V2 sebelum status ditulis. |
| 10 | Stok sublime berkurang + laporan pengeluaran + pembukuan | **SELESAI kode V2** | `kartu_stok OUT`, `jersey_sublime_potong_stok`, `laporan.pemakaian-bahan`, HPP `Dr 5000 / Cr 1200`, reversal, `jersey_sublime_usage`. |
| 11 | Uji sampai status order `selesai` | **SELESAI** | Test pertama mengubah order ke `selesai` lalu `JerseyStokService::selaraskan()`, cek stok, `kartu_stok`, snapshot, jurnal. |
| 12 | Laporan pengeluaran sublime tidak bertentangan dengan laporan jersey; jangan ganggu logika bisnis | **SELESAI kode V2 + UI** | Additive: tanpa `jersey_sublime_usage` tidak ada perubahan. UI kartu pemakaian ditambahkan di detail order (staging dulu, lalu V2). Test HTTP UI 4/4 (50). |
| 13 | Apakah parsial lain sudah diuji & selesai? | **BELUM SEMUA** | Lihat daftar di bawah. |

## Parsial yang masih terbuka

1. **Akuntansi selisih bahan** (`postSelisihPersediaan` / jurnal selisih) — belum dijurnal,
   sengaja ditunda agar mode aman tidak menyentuh `jurnal_umum`.
2. **Laporan `Selisih Bahan`** — belum dibuat.
3. **Chat saat aplikasi benar-benar tertutup** — butuh Web Push + service worker.
4. **Uji browser penuh** (badge taskbar, notifikasi OS, motion, kartu sublime, mobile) —
   NOT TESTED; semua bukti saat ini adalah test otomatis + kompilasi Vite.
5. **Migrasi database** — belum dijalankan agen; operator harus menjalankan
   `php artisan migrate` di lingkungan terisolasi lebih dulu.

## Batas

Produksi tidak disentuh, tidak ada akses `.env`/`oriondb`/server produksi, dan tidak ada
merge/deploy. Data uji hanya sintetis.
