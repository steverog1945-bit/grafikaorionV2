# Pengecekan Schema::has* - Status dan Checkpoint

## Hasil verifikasi (12 Des 2026)

- `Schema::hasColumn/hasTable/hasColumns` di `app/`: **117 kemunculan di 25 berkas**.
- **112** di antaranya memakai nama tabel/kolom statis. Semuanya dicek terhadap skema hasil
  migrasi penuh: **0 menunjuk tabel/kolom yang tidak ada**. Artinya di database
  yang migrasinya lengkap, semua pengecekan itu selalu bernilai benar (guard mati).
- **5** sisanya memakai nama dinamis (`$tabel`, `$kolom`) sehingga perlu dibaca manual.

## Mengapa belum dihapus semua

Penghapusan bukan sekadar delete baris: banyak guard membungkus fallback
(`if (! Schema::hasTable(...)) { return collect(); }`, `->when(Schema::has...`,
terraary, dan cabang `else`). Setiap situs harus dibaca lalu fallback-nya dibuang.
Audit menilai ini prioritas **Rendah** ("utang teknis, bukan masalah performa"),
dan sebagian guard mungkin disengaja untuk instalasi yang migrasinya tertinggal.
Pekerjaan ini disarankan dikerjakan sebagai satu tugas terpisah dengan suite penuh.

## Berkas berikutnya (urut jumlah)

| Berkas | Jumlah |
| --- | --- |
| app/Http/Controllers/TarifListrikDivisiController.php | 24 |
| app/Http/Controllers/ChatController.php | 18 |
| app/Http/Controllers/StickyNoteController.php | 10 |
| app/Http/Controllers/MesinController.php | 7 |
| app/Services/ListrikHpp.php | 7 |
| app/Services/JerseySublimeStokService.php | 5 |
| app/Http/Controllers/LaporanController.php | 5 |
| app/Console/Commands/RapikanDataCommand.php | 4 |
| app/Services/PenjualanCheckoutService.php | 4 |
| app/Console/Commands/ResetDataUjiCommand.php | 3 |
| app/Http/Controllers/SettingAplikasiController.php | 3 |
| app/Models/AppSetting.php | 3 |
| app/Http/Controllers/Jersey/JerseyOrderController.php | 3 |
| app/Http/Controllers/PengaturanTopbarController.php | 2 |
| app/Http/Controllers/ProdukController.php | 2 |
| app/Services/PemakaianAktualService.php | 2 |
| app/Services/RekonsiliasiNotaService.php | 2 |
| app/Support/HppTotal.php | 2 |
| sisanya (AuditLog, KedatanganBahan, KedatanganBahan, TopbarTab, AiNotaAudit, BiayaOverheadHpp, DashboardEksekutif, TerbayarSinkron) | 1 masing-masing |

Skrip verifikasi ulang tersedia di riwayat tugas; cara cepatnya:
`git grep -c -E "Schema::has(Column|Table)" -- app`.
