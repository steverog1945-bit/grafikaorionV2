<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: simpan asal-usul angka pemakaian sublime.
 *
 * Produksi mengukur kertas sublim dalam meter persegi (panjang x lebar)
 * atau langsung m2, bukan roll. Kolom qty tetap dalam satuan stok (roll)
 * supaya pemotongan stok, HPP, dan laporan lama tidak berubah; kolom di
 * sini hanya menyimpan besaran asli yang diinput operator agar bisa
 * diedit/diaudit tanpa menghitung ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jersey_sublime_usage')) {
            return;
        }

        Schema::table('jersey_sublime_usage', function (Blueprint $table) {
            if (! Schema::hasColumn('jersey_sublime_usage', 'panjang_m')) {
                $table->decimal('panjang_m', 12, 3)->nullable()->after('qty_estimasi');
            }
            if (! Schema::hasColumn('jersey_sublime_usage', 'lebar_m')) {
                $table->decimal('lebar_m', 12, 3)->nullable()->after('panjang_m');
            }
            if (! Schema::hasColumn('jersey_sublime_usage', 'luas_m2')) {
                $table->decimal('luas_m2', 15, 4)->nullable()->after('lebar_m');
            }
            if (! Schema::hasColumn('jersey_sublime_usage', 'luas_estimasi_m2')) {
                $table->decimal('luas_estimasi_m2', 15, 4)->nullable()->after('luas_m2');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('jersey_sublime_usage')) {
            return;
        }

        Schema::table('jersey_sublime_usage', function (Blueprint $table) {
            foreach (['luas_estimasi_m2', 'luas_m2', 'lebar_m', 'panjang_m'] as $kolom) {
                if (Schema::hasColumn('jersey_sublime_usage', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
