<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive printing + curring HPP.
 *
 * `hpp_snapshot` (bahan + finishing material) sengaja TIDAK diubah,
 * tidak di-redefine, tidak di-backfill. Baris lama dan mesin/produk lama
 * tetap nol. HPP total laporan tambahan = hpp_snapshot + hpp_printing +
 * hpp_curring. TIDAK ada perubahan jurnal pada slice additive ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mesin')) {
            Schema::table('mesin', function (Blueprint $table) {
                if (! Schema::hasColumn('mesin', 'printing_daya_watt')) {
                    $table->unsignedInteger('printing_daya_watt')->default(0);
                }
                if (! Schema::hasColumn('mesin', 'curring_daya_watt')) {
                    $table->unsignedInteger('curring_daya_watt')->default(0);
                }
                if (! Schema::hasColumn('mesin', 'printing_faktor_beban_persen')) {
                    $table->decimal('printing_faktor_beban_persen', 5, 2)->default(100);
                }
                if (! Schema::hasColumn('mesin', 'curring_faktor_beban_persen')) {
                    $table->decimal('curring_faktor_beban_persen', 5, 2)->default(100);
                }
            });
        }

        if (Schema::hasTable('produk')) {
            Schema::table('produk', function (Blueprint $table) {
                if (! Schema::hasColumn('produk', 'printing_jam_per_unit')) {
                    $table->decimal('printing_jam_per_unit', 15, 4)->default(0);
                }
                if (! Schema::hasColumn('produk', 'curring_jam_per_unit')) {
                    $table->decimal('curring_jam_per_unit', 15, 4)->default(0);
                }
            });
        }

        if (Schema::hasTable('transaksi_detail')) {
            Schema::table('transaksi_detail', function (Blueprint $table) {
                if (! Schema::hasColumn('transaksi_detail', 'hpp_printing')) {
                    $table->decimal('hpp_printing', 15, 2)->default(0);
                }
                if (! Schema::hasColumn('transaksi_detail', 'hpp_curring')) {
                    $table->decimal('hpp_curring', 15, 2)->default(0);
                }
            });
        }

        if (Schema::hasTable('app_settings') && ! Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->decimal('tarif_listrik_per_kwh', 12, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mesin')) {
            Schema::table('mesin', function (Blueprint $table) {
                foreach (['printing_daya_watt', 'curring_daya_watt', 'printing_faktor_beban_persen', 'curring_faktor_beban_persen'] as $column) {
                    if (Schema::hasColumn('mesin', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('produk')) {
            Schema::table('produk', function (Blueprint $table) {
                foreach (['printing_jam_per_unit', 'curring_jam_per_unit'] as $column) {
                    if (Schema::hasColumn('produk', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('transaksi_detail')) {
            Schema::table('transaksi_detail', function (Blueprint $table) {
                foreach (['hpp_printing', 'hpp_curring'] as $column) {
                    if (Schema::hasColumn('transaksi_detail', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('app_settings') && Schema::hasColumn('app_settings', 'tarif_listrik_per_kwh')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->dropColumn('tarif_listrik_per_kwh');
            });
        }
    }
};
