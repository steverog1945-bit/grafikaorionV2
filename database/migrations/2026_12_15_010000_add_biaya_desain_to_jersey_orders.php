<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biaya desain khusus order jersey.
 *
 * Sebelumnya biaya desain digabung ke "Biaya Tambahan" sehingga laporan
 * tidak bisa memisahkan pendapatan jasa desain dari biaya lain (mis. ongkos
 * kirim). Kolom terpisah ini hanya diisi bila order berstatus PERLU DESAIN
 * dan Operator Desain sudah dipilih - penjaganya ada di
 * JerseyOrderController (store/update), bukan hanya di tampilan.
 *
 * Additive: order lama otomatis bernilai 0 dan totalnya tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('jersey_orders', 'biaya_desain')) {
            Schema::table('jersey_orders', function (Blueprint $table) {
                $table->decimal('biaya_desain', 12, 2)->default(0)->after('additional_charge');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('jersey_orders', 'biaya_desain')) {
            Schema::table('jersey_orders', function (Blueprint $table) {
                $table->dropColumn('biaya_desain');
            });
        }
    }
};
