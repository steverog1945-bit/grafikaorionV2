<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pisahkan ESTIMASI BOM dari PEMAKAIAN BAHAN AKTUAL.
 *
 * transaksi_detail_bahan_pakai sudah menyimpan snapshot berapa bahan yang
 * DIPOTONG di order. Tidak ada catatan berapa yang BENAR-BENAR dipakai
 * produksi, sehingga produk yang dipilih desainer (mis. FLS280 1.1m) bisa
 * membuat satu bahan minus sementara bahan lain berlebih, dan bahan bersama
 * (lem/solvent) tidak terpotong.
 *
 * Tambahan ini non-destructive: snapshot estimasi tetap ada di kolom
 * qty_estimasi; qty_pakai menjadi qty aktual setelah dikoreksi produksi;
 * is_aktual menandai baris yang sudah dikoreksi. Reversal pembatalan tetap
 * memakai qty_pakai (aktual).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transaksi_detail_bahan_pakai')) {
            return;
        }

        Schema::table('transaksi_detail_bahan_pakai', function (Blueprint $table) {
            if (! Schema::hasColumn('transaksi_detail_bahan_pakai', 'is_aktual')) {
                $table->boolean('is_aktual')->default(false)->index();
            }
            if (! Schema::hasColumn('transaksi_detail_bahan_pakai', 'qty_estimasi')) {
                $table->decimal('qty_estimasi', 15, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('transaksi_detail_bahan_pakai')) {
            return;
        }

        Schema::table('transaksi_detail_bahan_pakai', function (Blueprint $table) {
            if (Schema::hasColumn('transaksi_detail_bahan_pakai', 'qty_estimasi')) {
                $table->dropColumn('qty_estimasi');
            }
            if (Schema::hasColumn('transaksi_detail_bahan_pakai', 'is_aktual')) {
                $table->dropColumn('is_aktual');
            }
        });
    }
};
