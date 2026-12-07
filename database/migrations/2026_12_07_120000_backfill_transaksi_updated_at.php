<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Monitoring Kasir mengurutkan baris dengan `ORDER BY transaksi.updated_at`
 * supaya indeks `transaksi_updated_at_index` terpakai (0,02 detik) - ekspresi
 * `COALESCE(updated_at, tgl_order)` mematikan indeks dan memaksa filesort
 * seluruh tabel (diukur 63-85 detik pada 1 juta nota).
 *
 * Nota lama bisa punya `updated_at` NULL (insertGetId() lama tanpa timestamps),
 * sehingga pada urutan DESC mereka akan terdorong ke paling bawah, padahal
 * sebelumnya diposisikan menurut `tgl_order`. Migrasi ini mengisi sekali nilai
 * itu supaya urutan halaman tetap sama dengan sebelum optimasi.
 *
 * Jalur insert yang ada sekarang (PenjualanCheckoutService,
 * PenjualanBarangController, QuotationController) sudah mengisi `updated_at`,
 * jadi baris baru tidak akan NULL lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('transaksi')
            ->whereNull('updated_at')
            ->whereNotNull('tgl_order')
            ->update(['updated_at' => DB::raw('tgl_order')]);
    }

    public function down(): void
    {
        // Tidak dikembalikan: mengosongkan lagi updated_at baris historis akan
        // mengubah urutan Monitoring Kasir tanpa alasan yang sebanding.
    }
};
