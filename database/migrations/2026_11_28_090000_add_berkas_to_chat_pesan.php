<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_pesan')) {
            return;
        }

        Schema::table('chat_pesan', function (Blueprint $table) {
            if (! Schema::hasColumn('chat_pesan', 'berkas')) {
                $table->string('berkas', 200)->nullable()->after('gambar');
            }
            if (! Schema::hasColumn('chat_pesan', 'berkas_nama')) {
                $table->string('berkas_nama', 160)->nullable()->after('berkas');
            }
            if (! Schema::hasColumn('chat_pesan', 'berkas_mime')) {
                $table->string('berkas_mime', 120)->nullable()->after('berkas_nama');
            }
            if (! Schema::hasColumn('chat_pesan', 'berkas_ukuran')) {
                $table->unsignedBigInteger('berkas_ukuran')->nullable()->after('berkas_mime');
            }
            if (! Schema::hasColumn('chat_pesan', 'berkas_hash')) {
                $table->string('berkas_hash', 64)->nullable()->after('berkas_ukuran');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_pesan')) {
            return;
        }

        Schema::table('chat_pesan', function (Blueprint $table) {
            foreach (['berkas_hash', 'berkas_ukuran', 'berkas_mime', 'berkas_nama', 'berkas'] as $kolom) {
                if (Schema::hasColumn('chat_pesan', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
