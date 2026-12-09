<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DAYA UMUM MESIN (NAMEPLATE) + FAKTOR BEBAN UMUM
 *
 * Sebelumnya HPP listrik hanya punya `printing_daya_watt` dan
 * `curring_daya_watt`. Dua kolom itu cukup untuk mesin cetak DTF, tetapi
 * tidak bisa menyimpan daya mesin yang bukan pencetak (mis. press roll
 * Pengda PD-1737C) tanpa memaksa angka press masuk ke kolom "printing".
 *
 * `daya_watt` + `faktor_beban_persen` adalah daya operasional umum mesin:
 * dipakai sebagai fallback printing bila `printing_daya_watt` masih 0.
 * Nilai di `printing_*` selalu menang bila diisi, jadi mesin yang sudah
 * punya angka printing tidak berubah.
 *
 * Curring tetap khusus Rhinotec DTF (lihat BiayaMesinHpp::adalahDtf()).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mesin')) {
            return;
        }

        Schema::table('mesin', function (Blueprint $table) {
            if (! Schema::hasColumn('mesin', 'daya_watt')) {
                $table->unsignedInteger('daya_watt')->default(0)
                    ->after('tampil_divisi')
                    ->comment('Daya operasional umum mesin (W). Fallback printing bila printing_daya_watt = 0.');
            }
            if (! Schema::hasColumn('mesin', 'faktor_beban_persen')) {
                $table->decimal('faktor_beban_persen', 5, 2)->default(100)
                    ->after('daya_watt')
                    ->comment('Faktor beban umum mesin (%). Fallback printing bila printing_faktor_beban_persen kosong.');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('mesin')) {
            return;
        }

        Schema::table('mesin', function (Blueprint $table) {
            foreach (['faktor_beban_persen', 'daya_watt'] as $kolom) {
                if (Schema::hasColumn('mesin', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
