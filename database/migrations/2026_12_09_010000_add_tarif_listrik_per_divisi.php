<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TARIF LISTRIK PER DIVISI (PER MESIN)
 *
 * Di aplikasi ini "divisi" = mesin (lihat DivisiService: tab divisi di
 * SPK/Produksi dibangun dari tabel mesin). Karena itu tarif listrik per
 * divisi disimpan di baris mesin masing-masing, bukan satu angka global
 * untuk seluruh pabrik.
 *
 * app_settings.tarif_listrik_per_kwh TETAP ADA dan dipakai sebagai tarif
 * DEFAULT (fallback) bila sebuah divisi belum diisi tarifnya. Dengan
 * begitu order lama + mesin yang lupa diisi tidak mendadak Rp 0.
 *
 * Nilai 0 = "ikut tarif default". Sengaja bukan NULL supaya query
 * penjumlahan tidak perlu COALESCE tambahan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mesin') && ! Schema::hasColumn('mesin', 'tarif_listrik_per_kwh')) {
            Schema::table('mesin', function (Blueprint $table) {
                $table->decimal('tarif_listrik_per_kwh', 14, 2)->default(0)
                    ->after('curring_faktor_beban_persen')
                    ->comment('Rp/kWh divisi (mesin). 0 = ikut tarif default app_settings.');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mesin') && Schema::hasColumn('mesin', 'tarif_listrik_per_kwh')) {
            Schema::table('mesin', function (Blueprint $table) {
                $table->dropColumn('tarif_listrik_per_kwh');
            });
        }
    }
};
