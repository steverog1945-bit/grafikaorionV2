<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            // Format teks tombol "Salin Tagihan" di Riwayat Penjualan. Dulu
            // disusun hardcode di view; sekarang Administrator bisa mengubah
            // susunannya tanpa deploy. Null/kosong = pakai format bawaan
            // (AppSetting::FORMAT_SALIN_TAGIHAN_DEFAULT).
            if (!Schema::hasColumn('app_settings', 'format_salin_tagihan')) {
                $table->text('format_salin_tagihan')->nullable()->after('nota_footer_text');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            if (Schema::hasColumn('app_settings', 'format_salin_tagihan')) {
                $table->dropColumn('format_salin_tagihan');
            }
        });
    }
};
